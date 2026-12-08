<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rol;
use Illuminate\View\View;

class RolController extends Controller
{
    /**
     * Matriz de permisos por módulo. Refleja exactamente las restricciones
     * aplicadas por el middleware `rol` en routes/web.php y por el sidebar.
     *
     * @var array<string, list<string>>
     */
    public const MATRIZ_PERMISOS = [
        'Dashboard General' => ['administrador'],
        'Reportes & Exportación' => ['administrador'],
        'Altas & Bajas de Productos' => ['administrador', 'gerente', 'almacen', 'compras'],
        'Inventario Unificado' => ['administrador', 'gerente', 'almacen', 'compras'],
        'Archivo de Bajas' => ['administrador', 'gerente'],
        'Ajustes, Recepciones, Transferencias y Envíos' => ['administrador', 'gerente', 'almacen'],
        'Administración de Ventas, Pagos, Devoluciones y Mensajes' => ['administrador', 'gerente', 'ventas'],
        'Proveedores, Órdenes de Compra y Nuevos SKUs' => ['administrador', 'gerente', 'compras'],
        'Alta / Baja de Empleados' => ['administrador', 'gerente'],
        'Sucursales & Sedes' => ['administrador'],
        'Bitácora del Sistema' => ['administrador'],
        'Roles y Permisos' => ['administrador'],
    ];

    /**
     * Roles registrados, número de usuarios por rol y matriz de permisos.
     */
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Rol::query()->withCount('usuarios')->orderBy('nombre')->get(),
            'matriz' => self::MATRIZ_PERMISOS,
            'columnas' => ['administrador', 'gerente', 'ventas', 'almacen', 'compras'],
        ]);
    }
}
