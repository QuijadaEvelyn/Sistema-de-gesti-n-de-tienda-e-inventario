<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class EmpleadoController extends Controller
{
    /**
     * Lista de roles exclusivos para empleados del sistema (visible para Administrador).
     * Los clientes no se gestionan aquí, ya que se registran de forma pública.
     *
     * @var list<string>
     */
    public const ROLES_EMPLEADOS = [
        'administrador',
        'gerente',
        'ventas',
        'almacen',
        'compras',
    ];

    /**
     * Roles operativos que un Gerente de Sucursal puede asignar dentro de su propia sede.
     *
     * @var list<string>
     */
    public const ROLES_OPERATIVOS_GERENTE = [
        'ventas',
        'almacen',
        'compras',
    ];

    /**
     * Muestra el catálogo paginado de usuarios y personal del sistema con buscador y filtros.
     * - Administrador: visualiza todos los usuarios y sedes.
     * - Gerente: visualiza únicamente los empleados operativos de su propia sucursal.
     */
    public function index(Request $request): View|JsonResponse
    {
        $authUser = $request->user();
        $esAdmin = $authUser && $authUser->esAdmin();
        $sucursalGerenteId = (! $esAdmin && $authUser?->sucursal_id) ? (int) $authUser->sucursal_id : null;

        $rolesPermitidos = $esAdmin ? self::ROLES_EMPLEADOS : self::ROLES_OPERATIVOS_GERENTE;
        $rolesFiltroDisponibles = $esAdmin ? [...self::ROLES_EMPLEADOS, 'cliente'] : self::ROLES_OPERATIVOS_GERENTE;
        $estadoFiltro = $request->string('estado')->lower()->trim()->toString();

        $baseQuery = Usuario::on('mysql')->with(['roles', 'sucursal']);

        if (! $esAdmin) {
            if ($sucursalGerenteId === null) {
                abort(403, 'Tu cuenta de gerente no tiene una sucursal asignada.');
            }

            $baseQuery->where('sucursal_id', $sucursalGerenteId)
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn(DB::raw('LOWER(nombre)'), ['administrador', 'admin', 'cliente']));
        }

        $totalUsuarios = (clone $baseQuery)->count();
        $totalActivos = (clone $baseQuery)->where('activo', true)->count();
        $totalInactivos = (clone $baseQuery)->where('activo', false)->count();

        $query = clone $baseQuery;

        // Filtro por término de búsqueda (nombre o correo)
        if ($buscar = $request->string('buscar')->trim()->toString()) {
            $query->where(function ($q) use ($buscar): void {
                $q->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%");
            });
        }

        // Filtro por rol específico
        if ($rolFiltro = $request->string('rol')->trim()->toString()) {
            $query->whereHas('roles', function ($q) use ($rolFiltro): void {
                $q->whereRaw('LOWER(nombre) = ?', [mb_strtolower($rolFiltro)]);
            });
        }

        // Filtro por estatus de actividad (soporta tanto `estado=activos|inactivos` como `activo=1|0`)
        if ($estadoFiltro === 'activos') {
            $query->where('activo', true);
        } elseif ($estadoFiltro === 'inactivos' || $estadoFiltro === 'baja') {
            $query->where('activo', false);
        } elseif ($request->filled('activo')) {
            $query->where('activo', $request->boolean('activo'));
        }

        $empleados = $query->orderBy('nombre')->paginate(10)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'data' => $empleados,
                'roles_disponibles' => $rolesFiltroDisponibles,
            ]);
        }

        return view('admin.empleados.index', [
            'empleados' => $empleados,
            'rolesDisponibles' => $rolesFiltroDisponibles,
            'rolesEmpleados' => $rolesPermitidos,
            'estadoFiltro' => $estadoFiltro ?: 'todos',
            'totalUsuarios' => $totalUsuarios,
            'totalActivos' => $totalActivos,
            'totalInactivos' => $totalInactivos,
            'sucursalGerente' => $sucursalGerenteId ? Sucursal::on('mysql')->find($sucursalGerenteId) : null,
        ]);
    }

    /**
     * Muestra el formulario para crear una nueva cuenta de empleado.
     */
    public function create(Request $request): View|JsonResponse
    {
        $authUser = $request->user();
        $esAdmin = $authUser && $authUser->esAdmin();

        if (! $esAdmin && empty($authUser?->sucursal_id)) {
            abort(403, 'Tu cuenta de gerente no tiene una sucursal asignada.');
        }

        $rolesPermitidos = $esAdmin ? self::ROLES_EMPLEADOS : self::ROLES_OPERATIVOS_GERENTE;
        $roles = Rol::on('mysql')->whereIn(DB::raw('LOWER(nombre)'), $rolesPermitidos)->get();

        $sucursales = Schema::connection('mysql')->hasTable('sucursales')
            ? ($esAdmin
                ? Sucursal::on('mysql')->where('activa', true)->orderBy('id')->get()
                : Sucursal::on('mysql')->where('id', $authUser->sucursal_id)->get())
            : collect();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'roles' => $roles,
                'roles_permitidos' => $rolesPermitidos,
                'sucursales' => $sucursales,
            ]);
        }

        return view('admin.empleados.create', [
            'roles' => $roles,
            'rolesPermitidos' => $rolesPermitidos,
            'sucursales' => $sucursales,
            'sucursalFija' => ! $esAdmin ? $sucursales->first() : null,
        ]);
    }

    /**
     * Registra un nuevo empleado en el sistema asignándole su rol y sucursal correspondientes.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $authUser = $request->user();
        $esAdmin = $authUser && $authUser->esAdmin();

        if (! $esAdmin && empty($authUser?->sucursal_id)) {
            abort(403, 'Tu cuenta de gerente no tiene una sucursal asignada.');
        }

        $rolesPermitidos = $esAdmin ? self::ROLES_EMPLEADOS : self::ROLES_OPERATIVOS_GERENTE;

        if ($request->filled('rol_id') && ! $request->filled('rol')) {
            $rolPorId = Rol::on('mysql')->find((int) $request->input('rol_id'));
            if ($rolPorId !== null) {
                $request->merge(['rol' => mb_strtolower(trim((string) $rolPorId->nombre))]);
            }
        } elseif ($request->filled('rol') && is_string($request->input('rol'))) {
            $request->merge(['rol' => mb_strtolower(trim((string) $request->input('rol')))]);
        }

        $rolSolicitado = (string) $request->input('rol', '');
        $reglasSucursal = ($esAdmin && $rolSolicitado === 'gerente')
            ? ['required', 'integer', 'exists:sucursales,id']
            : ['nullable', 'integer', 'exists:sucursales,id'];

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:usuarios,email'],
            'password' => ['required', 'string', Password::min(8)],
            'rol' => ['required', 'string', Rule::in($rolesPermitidos)],
            'sucursal_id' => $reglasSucursal,
            'activo' => ['nullable', 'boolean'],
        ], [
            'sucursal_id.required' => 'Debes asignar una sucursal específica para una cuenta con rol de Gerente.',
        ]);

        $rolCanonico = mb_strtolower(trim((string) $validated['rol']));
        if (! $esAdmin && in_array($rolCanonico, ['administrador', 'admin', 'gerente'], true)) {
            abort(403, 'Acceso denegado: no tienes autorización para asignar ese rol.');
        }

        $sucursalIdAsignada = $esAdmin
            ? (! empty($validated['sucursal_id']) ? (int) $validated['sucursal_id'] : null)
            : (int) $authUser->sucursal_id;

        $emailLimpio = Str::lower($validated['email']);

        /** @var Usuario $empleado */
        $empleado = DB::connection('mysql')->transaction(function () use ($validated, $rolCanonico, $emailLimpio, $sucursalIdAsignada, $request): Usuario {
            // Resolver el rol específico solicitado (Gerente, Ventas, Almacén, Compras o Administrador) sin caer jamás en Administrador por defecto
            $rolModel = Rol::on('mysql')
                ->whereRaw('LOWER(nombre) = ?', [$rolCanonico])
                ->first();

            if (! $rolModel) {
                $rolModel = Rol::on('mysql')->create([
                    'nombre' => $rolCanonico,
                    'descripcion' => 'Rol de personal: '.Str::headline($rolCanonico),
                ]);
            }

            $datosUsuario = [
                'nombre' => $validated['nombre'],
                'email' => $emailLimpio,
                'password' => Hash::make($validated['password']),
                'activo' => $request->boolean('activo', true),
            ];

            if (Schema::connection('mysql')->hasColumn('usuarios', 'sucursal_id')) {
                $datosUsuario['sucursal_id'] = $sucursalIdAsignada;
            }

            if (Schema::connection('mysql')->hasColumn('usuarios', 'rol_id')) {
                $datosUsuario['rol_id'] = (int) $rolModel->id;
            }

            $usuario = Usuario::on('mysql')->create($datosUsuario);

            // Sincronizar exclusivamente el rol_id específico en usuario_rol (eliminando cualquier rol espurio)
            $usuario->roles()->sync([(int) $rolModel->id]);
            $usuario->load('roles');

            return $usuario;
        });

        try {
            if (Schema::connection('sucursal')->hasTable('bitacoras')) {
                Bitacora::create([
                    'usuario_id' => auth()->id(),
                    'accion' => 'EMPLEADO_CREADO',
                    'tabla_afectada' => 'usuarios',
                    'registro_id' => $empleado->id,
                    'detalle' => [
                        'nombre' => $empleado->nombre,
                        'email' => $empleado->email,
                        'rol' => $validated['rol'],
                        'sucursal_id' => $sucursalIdAsignada,
                        'creado_por' => auth()->user()?->email,
                    ],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // No bloquear creación si bitácora no está disponible
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => "Cuenta de empleado para '{$empleado->nombre}' creada exitosamente con rol '{$validated['rol']}'.",
                'empleado' => [
                    'id' => $empleado->id,
                    'nombre' => $empleado->nombre,
                    'email' => $empleado->email,
                    'rol' => $validated['rol'],
                    'sucursal_id' => $sucursalIdAsignada,
                    'activo' => $empleado->activo,
                ],
            ], 201);
        }

        return redirect()->route('admin.empleados.index')->with(
            'status',
            "Empleado '{$empleado->nombre}' creado exitosamente con rol '{$validated['rol']}'."
        );
    }

    /**
     * Muestra el formulario para editar la información o rol de un empleado.
     */
    public function edit(Request $request, Usuario $empleado): View|JsonResponse
    {
        $this->autorizarGestionEmpleado($request, $empleado);

        $authUser = $request->user();
        $esAdmin = $authUser && $authUser->esAdmin();
        $rolesPermitidos = $esAdmin ? self::ROLES_EMPLEADOS : self::ROLES_OPERATIVOS_GERENTE;

        $empleado->loadMissing(['roles', 'sucursal']);
        $roles = Rol::on('mysql')->whereIn(DB::raw('LOWER(nombre)'), $rolesPermitidos)->get();
        $sucursales = Schema::connection('mysql')->hasTable('sucursales')
            ? ($esAdmin
                ? Sucursal::on('mysql')->where('activa', true)->orderBy('id')->get()
                : Sucursal::on('mysql')->where('id', $authUser->sucursal_id)->get())
            : collect();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'empleado' => $empleado,
                'roles' => $roles,
                'roles_permitidos' => $rolesPermitidos,
            ]);
        }

        return view('admin.empleados.edit', [
            'empleado' => $empleado,
            'roles' => $roles,
            'rolesPermitidos' => $rolesPermitidos,
            'sucursales' => $sucursales,
            'sucursalFija' => ! $esAdmin ? $sucursales->first() : null,
        ]);
    }

    /**
     * Actualiza los datos, rol o estatus de actividad de un empleado.
     */
    public function update(Request $request, Usuario $empleado): RedirectResponse|JsonResponse
    {
        $this->autorizarGestionEmpleado($request, $empleado);

        $authUser = $request->user();
        $esAdmin = $authUser && $authUser->esAdmin();
        $rolesPermitidos = $esAdmin ? self::ROLES_EMPLEADOS : self::ROLES_OPERATIVOS_GERENTE;

        if ($request->filled('rol_id') && ! $request->filled('rol')) {
            $rolPorId = Rol::on('mysql')->find((int) $request->input('rol_id'));
            if ($rolPorId !== null) {
                $request->merge(['rol' => mb_strtolower(trim((string) $rolPorId->nombre))]);
            }
        } elseif ($request->filled('rol') && is_string($request->input('rol'))) {
            $request->merge(['rol' => mb_strtolower(trim((string) $request->input('rol')))]);
        }

        $rolSolicitado = (string) $request->input('rol', '');
        $reglasSucursalUpdate = ($esAdmin && $rolSolicitado === 'gerente' && empty($empleado->sucursal_id))
            ? ['required', 'integer', 'exists:sucursales,id']
            : ['nullable', 'integer', 'exists:sucursales,id'];

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('usuarios', 'email')->ignore($empleado->id)],
            'password' => ['nullable', 'string', Password::min(8)],
            'rol' => ['required', 'string', Rule::in($rolesPermitidos)],
            'sucursal_id' => $reglasSucursalUpdate,
            'activo' => ['required', 'boolean'],
        ], [
            'sucursal_id.required' => 'Debes asignar una sucursal específica para una cuenta con rol de Gerente.',
        ]);

        $rolCanonico = mb_strtolower(trim((string) $validated['rol']));
        if (! $esAdmin && in_array($rolCanonico, ['administrador', 'admin', 'gerente'], true)) {
            abort(403, 'Acceso denegado: no tienes autorización para asignar ese rol.');
        }

        $emailLimpio = Str::lower($validated['email']);

        DB::connection('mysql')->transaction(function () use ($empleado, $validated, $rolCanonico, $emailLimpio, $esAdmin, $authUser): void {
            $rolModel = Rol::on('mysql')
                ->whereRaw('LOWER(nombre) = ?', [$rolCanonico])
                ->first();

            if (! $rolModel) {
                $rolModel = Rol::on('mysql')->create([
                    'nombre' => $rolCanonico,
                    'descripcion' => 'Rol de personal: '.Str::headline($rolCanonico),
                ]);
            }

            $datosActualizar = [
                'nombre' => $validated['nombre'],
                'email' => $emailLimpio,
                'activo' => (bool) $validated['activo'],
            ];

            if (Schema::connection('mysql')->hasColumn('usuarios', 'sucursal_id')) {
                $datosActualizar['sucursal_id'] = $esAdmin
                    ? (! empty($validated['sucursal_id']) ? (int) $validated['sucursal_id'] : ($rolCanonico === 'administrador' ? null : $empleado->sucursal_id))
                    : (int) $authUser->sucursal_id;
            }

            if (Schema::connection('mysql')->hasColumn('usuarios', 'rol_id')) {
                $datosActualizar['rol_id'] = (int) $rolModel->id;
            }

            if (! empty($validated['password'])) {
                $datosActualizar['password'] = Hash::make($validated['password']);
                $datosActualizar['remember_token'] = Str::random(60);
            }

            $empleado->update($datosActualizar);
            $empleado->roles()->sync([(int) $rolModel->id]);
            $empleado->unsetRelation('roles');
        });

        try {
            if (Schema::connection('sucursal')->hasTable('bitacoras')) {
                Bitacora::create([
                    'usuario_id' => auth()->id(),
                    'accion' => 'EMPLEADO_ACTUALIZADO',
                    'tabla_afectada' => 'usuarios',
                    'registro_id' => $empleado->id,
                    'detalle' => [
                        'nombre' => $empleado->nombre,
                        'email' => $empleado->email,
                        'rol' => $validated['rol'],
                        'activo' => $empleado->activo,
                        'actualizado_por' => auth()->user()?->email,
                    ],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // No bloquear actualización si bitácora no está disponible
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => "Empleado '{$empleado->nombre}' actualizado correctamente.",
            ]);
        }

        return redirect()->route('admin.empleados.index')->with(
            'status',
            "Empleado '{$empleado->nombre}' actualizado correctamente."
        );
    }

    /**
     * Alterna el estatus de activación de un empleado o lo desactiva lógicamente.
     * Impide que el usuario actual desactive su propia cuenta y protege el aislamiento de sucursal.
     */
    public function destroy(Request $request, Usuario $empleado): RedirectResponse|JsonResponse
    {
        if ((int) $empleado->id === (int) auth()->id()) {
            $mensajeError = 'No puedes desactivar o eliminar tu propia cuenta.';

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $mensajeError], 403);
            }

            return back()->withErrors(['error' => $mensajeError]);
        }

        $this->autorizarGestionEmpleado($request, $empleado);

        $nuevoEstado = ! $empleado->activo;

        DB::connection('mysql')->transaction(function () use ($empleado, $nuevoEstado): void {
            $empleado->update(['activo' => $nuevoEstado]);
        });

        try {
            if (Schema::connection('sucursal')->hasTable('bitacoras')) {
                Bitacora::create([
                    'usuario_id' => auth()->id(),
                    'accion' => $nuevoEstado ? 'EMPLEADO_REACTIVADO' : 'EMPLEADO_DESACTIVADO',
                    'tabla_afectada' => 'usuarios',
                    'registro_id' => $empleado->id,
                    'detalle' => [
                        'empleado_email' => $empleado->email,
                        'nuevo_estado_activo' => $nuevoEstado,
                        'modificado_por' => auth()->user()?->email,
                    ],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // No bloquear desactivación si bitácora no está disponible
        }

        $mensaje = $nuevoEstado
            ? "Empleado '{$empleado->nombre}' reactivado exitosamente."
            : "Empleado '{$empleado->nombre}' desactivado exitosamente.";

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $mensaje]);
        }

        return redirect()->route('admin.empleados.index')->with('status', $mensaje);
    }

    /**
     * Garantiza que un Gerente de Sucursal solo pueda gestionar personal operativo de su propia sede.
     */
    protected function autorizarGestionEmpleado(Request $request, Usuario $empleado): void
    {
        $authUser = $request->user();

        if (! $authUser || $authUser->esAdmin()) {
            return;
        }

        if (empty($authUser->sucursal_id) || (int) $empleado->sucursal_id !== (int) $authUser->sucursal_id) {
            abort(403, 'Acceso denegado: solo puedes gestionar personal asignado a tu propia sucursal.');
        }

        if ($empleado->esAdmin() || $empleado->esGerente()) {
            abort(403, 'Acceso denegado: un gerente no puede modificar ni desactivar cuentas de administrador o gerencia.');
        }
    }
}
