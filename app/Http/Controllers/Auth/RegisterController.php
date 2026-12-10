<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\CheckoutSimuladoController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\IsolateTabSession;
use App\Models\Bitacora;
use App\Models\Carrito;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /**
     * Muestra el formulario público de registro de clientes unificado en el Drawer Lateral.
     */
    public function showRegistrationForm(Request $request): View|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Formulario de registro de nuevo cliente de ARCHIVUM.',
            ]);
        }

        $productos = Schema::hasTable('productos')
            ? Producto::with(['catalogo', 'libro', 'disco', 'coleccionable', 'variantesSku.existencias'])
                ->where('activo', true)
                ->orderByDesc('precio')
                ->get()
            : collect();

        return view('auth.register', [
            'productos' => $productos,
            'drawerAutoOpen' => true,
            'drawerDefaultTab' => 'register',
        ]);
    }

    /**
     * Procesa el registro de un nuevo cliente, asignando el rol 'cliente' por defecto
     * y creando automáticamente su perfil de cliente y su carrito de compras personal.
     */
    public function register(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'apellidos' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:usuarios,email', 'unique:clientes,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'telefono' => ['required', 'string', 'regex:/^[0-9]+$/', 'digits_between:8,15'],
        ], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
            'email.unique' => 'Este correo electrónico ya se encuentra registrado en ARCHIVUM.',
            'telefono.required' => 'El número de teléfono es obligatorio.',
            'telefono.regex' => 'El teléfono solo puede contener números, no se permiten letras ni símbolos.',
            'telefono.digits_between' => 'El teléfono debe contener entre 8 y 15 dígitos numéricos.',
        ]);

        /** @var Usuario $usuario */
        $usuario = DB::connection('mysql')->transaction(function () use ($validated, $request): Usuario {
            // 1. Crear la cuenta de Usuario con contraseña cifrada (Hash::make)
            $usuario = Usuario::on('mysql')->create([
                'nombre' => $validated['nombre'],
                'email' => Str::lower($validated['email']),
                'password' => Hash::make($validated['password']),
                'activo' => true,
            ]);

            // 2. Asignar estrictamente el rol 'cliente'
            $rolCliente = Rol::on('mysql')->firstOrCreate(
                ['nombre' => 'cliente'],
                ['descripcion' => 'Cliente de la tienda y catálogo público']
            );
            $usuario->roles()->sync([$rolCliente->id]);

            // 3. Crear y persistir el perfil de Cliente vinculado a la cuenta en la misma conexión/transacción
            $cliente = Cliente::on('mysql')->create([
                'usuario_id' => $usuario->id,
                'nombre' => $validated['nombre'],
                'apellidos' => $validated['apellidos'],
                'email' => Str::lower($validated['email']),
                'telefono' => $validated['telefono'] ?? null,
            ]);

            // 4. Inicializar el carrito personal del nuevo cliente usando el cliente->id persistido en `mysql`
            Carrito::on('mysql')->firstOrCreate([
                'cliente_id' => $cliente->id,
            ]);

            // 5. Registro de auditoría en Bitácora dentro de la misma conexión/transacción `mysql`
            Bitacora::on('mysql')->create([
                'usuario_id' => $usuario->id,
                'accion' => 'CLIENTE_REGISTRADO',
                'tabla_afectada' => 'usuarios',
                'registro_id' => $usuario->id,
                'detalle' => [
                    'email' => $usuario->email,
                    'cliente_id' => $cliente->id,
                    'rol' => 'cliente',
                ],
                'ip' => $request->ip() ?? '127.0.0.1',
                'created_at' => now(),
            ]);

            return $usuario;
        });

        // 6. Inicio de sesión automático y vinculación exclusiva con el tab_token de la pestaña actual
        Auth::login($usuario);
        $existingTabs = (array) $request->session()->get(IsolateTabSession::SESSION_MAP_KEY, []);
        if (empty($existingTabs)) {
            $request->session()->regenerate();
        }

        CheckoutSimuladoController::sincronizarCarritoTrasLogin($usuario);

        $incomingTabToken = $request->input('tab_token')
            ?: $request->header('X-Tab-Token')
            ?: IsolateTabSession::resolveTabId($request);

        $tabSessionId = IsolateTabSession::bindAuthenticatedTab(
            $request,
            $usuario,
            is_string($incomingTabToken) ? trim($incomingTabToken) : null
        );

        $intended = $request->input('intended') ?? session('url.intended');
        $redirectUrl = route('public.home');

        if (is_string($intended) && Str::contains($intended, ['/checkout', 'checkout'])) {
            $redirectUrl = route('checkout.index');
        } elseif (! empty(session('carrito_archivum', [])) && $request->filled('intended') && Str::contains((string) $intended, 'checkout')) {
            $redirectUrl = route('checkout.index');
        } elseif (is_string($intended) && $this->esUrlIntendedPublicaSegura($intended)) {
            $redirectUrl = $intended;
        }

        $request->session()->forget('url.intended');
        $redirectUrl = IsolateTabSession::appendTabQueryToUrl($redirectUrl, $tabSessionId);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Registro completado exitosamente. ¡Bienvenido a ARCHIVUM!',
                'tab_token' => $tabSessionId,
                'tab_session_id' => $tabSessionId,
                'user' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->nombre,
                    'email' => $usuario->email,
                    'roles' => ['cliente'],
                ],
                'redirect' => $redirectUrl,
            ], 201);
        }

        return redirect()->to($redirectUrl)->with('status', '¡Registro completado con éxito! Bienvenido a ARCHIVUM.');
    }

    /**
     * Verifica si una URL intended corresponde a una página pública válida para clientes.
     */
    protected function esUrlIntendedPublicaSegura(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return false;
        }

        $path = (string) (parse_url($trimmed, PHP_URL_PATH) ?? '');
        if ($path === '') {
            return false;
        }

        $prefijosBloqueados = ['/admin', '/ventas', '/almacen', '/compras', '/login', '/register', '/logout', '/carrito/'];
        foreach ($prefijosBloqueados as $prefijo) {
            if (Str::startsWith($path, $prefijo)) {
                return false;
            }
        }

        return true;
    }
}
