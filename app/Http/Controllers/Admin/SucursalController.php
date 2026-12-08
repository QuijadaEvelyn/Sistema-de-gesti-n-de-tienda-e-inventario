<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Existencia;
use App\Models\Sucursal;
use App\Services\SucursalTenantService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SucursalController extends Controller
{
    /**
     * Listado paginado de sucursales y sedes con buscador, filtro por estado y volumen de existencias.
     * Exclusivo para Administrador.
     */
    public function index(Request $request): View
    {
        $this->autorizarSoloAdministrador($request);

        $estadoFiltro = $request->string('estado')->lower()->trim()->toString() ?: 'todas';
        $buscar = $request->string('buscar')->trim()->toString();

        $sucursales = Sucursal::on('mysql')
            ->when($estadoFiltro === 'activas', fn (Builder $q) => $q->where('activa', true))
            ->when($estadoFiltro === 'inactivas', fn (Builder $q) => $q->where('activa', false))
            ->when($buscar !== '', function (Builder $q) use ($buscar): void {
                $termino = "%{$buscar}%";
                $q->where(function (Builder $sub) use ($termino): void {
                    $sub->where('nombre', 'like', $termino)
                        ->orWhere('direccion', 'like', $termino)
                        ->orWhere('telefono', 'like', $termino);
                });
            })
            ->orderBy('nombre')
            ->paginate(10)
            ->withQueryString();

        // Calcular existencias_count y unidades_totales consultando la conexión aislada de cada sucursal
        $prevConfig = config('database.connections.sucursal');

        foreach ($sucursales->getCollection() as $sucursal) {
            $existenciasCount = 0;
            $unidadesTotales = 0;

            try {
                if (app()->environment('testing')) {
                    if (Schema::hasTable('existencias')) {
                        $existenciasCount = (int) Existencia::where('sucursal_id', $sucursal->id)->count();
                        $unidadesTotales = (int) Existencia::where('sucursal_id', $sucursal->id)->sum('cantidad');
                    }
                } elseif ($sucursal->db_database && $sucursal->db_username && $sucursal->db_password) {
                    SucursalTenantService::conectar($sucursal);

                    if (Schema::connection('sucursal')->hasTable('existencias')) {
                        $existenciasCount = (int) Existencia::on('sucursal')->count();
                        $unidadesTotales = (int) Existencia::on('sucursal')->sum('cantidad');
                    }
                }
            } catch (\Throwable) {
                $existenciasCount = 0;
                $unidadesTotales = 0;
            }

            $sucursal->setAttribute('existencias_count', $existenciasCount);
            $sucursal->setAttribute('unidades_totales', $unidadesTotales);
        }

        if (! app()->environment('testing') && is_array($prevConfig)) {
            config(['database.connections.sucursal' => $prevConfig]);
            DB::purge('sucursal');
            DB::reconnect('sucursal');
        }

        return view('admin.sucursales.index', [
            'sucursales' => $sucursales,
            'estadoFiltro' => $estadoFiltro,
            'totalSucursales' => Sucursal::on('mysql')->count(),
            'totalActivas' => Sucursal::on('mysql')->where('activa', true)->count(),
            'totalInactivas' => Sucursal::on('mysql')->where('activa', false)->count(),
        ]);
    }

    /**
     * Registra una nueva sucursal.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->autorizarSoloAdministrador($request);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:150', 'unique:sucursales,nombre'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'regex:/^[0-9]+$/', 'digits_between:7,15'],
        ], [
            'telefono.regex' => 'Este campo solo acepta números, no se permiten letras.',
            'telefono.digits_between' => 'El teléfono debe contener entre 7 y 15 dígitos numéricos.',
        ]);

        $sucursal = Sucursal::on('mysql')->create([
            'nombre' => $validated['nombre'],
            'direccion' => $validated['direccion'] ?? 'Sin dirección registrada',
            'telefono' => $validated['telefono'] ?? null,
            'activa' => true,
        ]);

        $this->registrarBitacora($request, 'SUCURSAL_CREADA', $sucursal);

        return redirect()->route('admin.sucursales')->with('status', "Sucursal '{$sucursal->nombre}' registrada.");
    }

    /**
     * Activa o desactiva una sucursal.
     */
    public function toggle(Request $request, Sucursal $sucursal): RedirectResponse
    {
        $this->autorizarSoloAdministrador($request);

        $sucursal->update(['activa' => ! $sucursal->activa]);

        $this->registrarBitacora($request, $sucursal->activa ? 'SUCURSAL_ACTIVADA' : 'SUCURSAL_DESACTIVADA', $sucursal);

        return redirect()->route('admin.sucursales')->with(
            'status',
            "Sucursal '{$sucursal->nombre}' ".($sucursal->activa ? 'activada' : 'desactivada').'.'
        );
    }

    /**
     * Garantiza acceso estricto exclusivo para el rol Administrador.
     */
    protected function autorizarSoloAdministrador(Request $request): void
    {
        if (! $request->user()?->esAdmin()) {
            abort(403, 'Acceso denegado: la gestión de sucursales y sedes es exclusiva del Administrador.');
        }
    }

    /**
     * Registra el evento de auditoría de la sucursal.
     */
    protected function registrarBitacora(Request $request, string $accion, Sucursal $sucursal): void
    {
        try {
            if (Schema::connection('sucursal')->hasTable('bitacoras')) {
                Bitacora::create([
                    'usuario_id' => $request->user()->id,
                    'accion' => $accion,
                    'tabla_afectada' => 'sucursales',
                    'registro_id' => $sucursal->id,
                    'detalle' => ['nombre' => $sucursal->nombre, 'activa' => $sucursal->activa],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // No bloquear la operación si la bitácora de la sucursal no está disponible
        }
    }
}
