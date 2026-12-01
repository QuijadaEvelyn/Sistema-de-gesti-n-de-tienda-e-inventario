<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SucursalController extends Controller
{
    /**
     * Listado paginado de sucursales y sedes con buscador, filtro por estado y volumen de existencias.
     */
    public function index(Request $request): View
    {
        $estadoFiltro = $request->string('estado')->lower()->trim()->toString() ?: 'todas';
        $buscar = $request->string('buscar')->trim()->toString();

        $sucursales = Sucursal::query()
            ->withCount('existencias')
            ->withSum('existencias as unidades_totales', 'cantidad')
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

        return view('admin.sucursales.index', [
            'sucursales' => $sucursales,
            'estadoFiltro' => $estadoFiltro,
            'totalSucursales' => Sucursal::count(),
            'totalActivas' => Sucursal::where('activa', true)->count(),
            'totalInactivas' => Sucursal::where('activa', false)->count(),
        ]);
    }

    /**
     * Registra una nueva sucursal.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:150', 'unique:sucursales,nombre'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
        ]);

        $sucursal = Sucursal::create([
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
        $sucursal->update(['activa' => ! $sucursal->activa]);

        $this->registrarBitacora($request, $sucursal->activa ? 'SUCURSAL_ACTIVADA' : 'SUCURSAL_DESACTIVADA', $sucursal);

        return redirect()->route('admin.sucursales')->with(
            'status',
            "Sucursal '{$sucursal->nombre}' ".($sucursal->activa ? 'activada' : 'desactivada').'.'
        );
    }

    /**
     * Registra el evento de auditoría de la sucursal.
     */
    protected function registrarBitacora(Request $request, string $accion, Sucursal $sucursal): void
    {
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
}
