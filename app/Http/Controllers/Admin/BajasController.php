<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BajasController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $categoria = $request->query('categoria', 'todos');
        $buscar = trim((string) $request->query('buscar', ''));

        $productosBaja = Producto::on('mysql')
            ->with(['catalogo', 'libro', 'disco', 'coleccionable'])
            ->where('activo', false)
            ->orderByDesc('updated_at')
            ->get();

        $empleadosQuery = Usuario::on('mysql')
            ->with(['roles', 'sucursal'])
            ->where('activo', false)
            ->whereHas('roles', fn ($q) => $q->whereNotIn('nombre', ['cliente', 'Cliente']));

        if ($user && ! $user->esAdmin() && $user->sucursal_id) {
            $empleadosQuery->where('sucursal_id', $user->sucursal_id);
        }

        $empleadosBaja = $empleadosQuery->orderByDesc('updated_at')->get();

        $items = collect();

        foreach ($productosBaja as $prod) {
            $catNombre = mb_strtolower($prod->catalogo?->nombre ?? '');
            $tipoCat = 'coleccionables';
            $badge = 'Coleccionables';
            $detalle = $prod->coleccionable?->fabricante ?? 'Coleccionable';

            if ($prod->libro || str_contains($catNombre, 'libro')) {
                $tipoCat = 'libros';
                $badge = 'Libros';
                $detalle = $prod->libro?->autor ?? 'Libro';
            } elseif ($prod->disco || str_contains($catNombre, 'disco') || str_contains($catNombre, 'vinilo')) {
                $tipoCat = 'discos';
                $badge = 'Discos / Vinilos';
                $detalle = $prod->disco?->artista ?? 'Disco / Vinilo';
            }

            $items->push([
                'tipo' => 'producto',
                'categoria' => $tipoCat,
                'badge' => $badge,
                'id' => $prod->id,
                'identificador' => $prod->sku,
                'nombre' => $prod->nombre,
                'detalle' => $detalle,
                'fecha_baja' => $prod->updated_at,
            ]);
        }

        foreach ($empleadosBaja as $emp) {
            $rolesStr = $emp->roles->pluck('nombre')->implode(', ') ?: 'Empleado';
            $sucStr = $emp->sucursal?->nombre ?? 'Sin sede';

            $items->push([
                'tipo' => 'usuario',
                'categoria' => 'empleados',
                'badge' => 'Empleados',
                'id' => $emp->id,
                'identificador' => $emp->email,
                'nombre' => $emp->nombre,
                'detalle' => "{$rolesStr} · {$sucStr}",
                'fecha_baja' => $emp->updated_at,
            ]);
        }

        $contadores = [
            'todos' => $items->count(),
            'libros' => $items->where('categoria', 'libros')->count(),
            'discos' => $items->where('categoria', 'discos')->count(),
            'coleccionables' => $items->where('categoria', 'coleccionables')->count(),
            'empleados' => $items->where('categoria', 'empleados')->count(),
        ];

        $filtrados = $items->filter(function (array $item) use ($categoria, $buscar): bool {
            if ($categoria !== 'todos' && $item['categoria'] !== $categoria) {
                return false;
            }
            if ($buscar !== '') {
                $q = mb_strtolower($buscar);
                $haystack = mb_strtolower($item['identificador'] . ' ' . $item['nombre'] . ' ' . $item['detalle']);

                return str_contains($haystack, $q);
            }

            return true;
        })->values();

        return view('admin.bajas.index', [
            'items' => $filtrados,
            'contadores' => $contadores,
            'categoria' => $categoria,
            'buscar' => $buscar,
        ]);
    }

    public function reactivar(Request $request, string $tipo, int $id): RedirectResponse
    {
        $user = Auth::user();

        if ($tipo === 'producto') {
            $producto = Producto::on('mysql')->findOrFail($id);
            $producto->update(['activo' => true]);
            $nombre = $producto->nombre;
        } elseif ($tipo === 'usuario') {
            $usuario = Usuario::on('mysql')->findOrFail($id);
            if ($user && ! $user->esAdmin() && (int) $usuario->sucursal_id !== (int) $user->sucursal_id) {
                abort(403, 'No puedes reactivar personal de otra sucursal.');
            }
            $usuario->update(['activo' => true]);
            $nombre = $usuario->nombre;
        } else {
            abort(404);
        }

        try {
            Bitacora::create([
                'usuario_id' => $user?->id,
                'accion' => 'REACTIVACION_' . strtoupper($tipo),
                'descripcion' => "Reactivación de {$tipo} #{$id} ({$nombre}) desde Archivo de Bajas.",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
            // No bloquear reactivación si bitácora no está disponible
        }

        return redirect()
            ->route('admin.bajas.index', $request->only(['categoria', 'buscar']))
            ->with('status', "«{$nombre}» fue reactivado correctamente.");
    }
}
