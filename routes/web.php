<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\BajasController;
use App\Http\Controllers\Admin\BitacoraController;
use App\Http\Controllers\Admin\ComprasController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmpleadoController;
use App\Http\Controllers\Admin\InventarioController;
use App\Http\Controllers\Admin\MensajeContactoController;
use App\Http\Controllers\Admin\ProductoController;
use App\Http\Controllers\Admin\ReporteController;
use App\Http\Controllers\Admin\RolController;
use App\Http\Controllers\Admin\SucursalController;
use App\Http\Controllers\Admin\VentasController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\CatalogoPublicoController;
use App\Http\Controllers\CheckoutSimuladoController;
use App\Http\Controllers\EnvioSimuladoController;
use App\Http\Controllers\PedidoController;
use App\Http\Middleware\IsolateTabSession;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - ARCHIVUM Sistema de Tienda & Inventario de Coleccionables
|--------------------------------------------------------------------------
*/

// =========================================================================
// 1. Portal Público de Navegación por Categorías, Carrito y Checkout Simulado
// =========================================================================
Route::middleware('reservas.liberar')->group(function (): void {
    Route::get('/', [CatalogoPublicoController::class, 'home'])->name('public.home');
    Route::get('/catalogo/libros', [CatalogoPublicoController::class, 'libros'])->name('public.libros');
    Route::get('/catalogo/discos', [CatalogoPublicoController::class, 'vinilos'])->name('public.discos');
    Route::get('/catalogo/vinilos', [CatalogoPublicoController::class, 'vinilos'])->name('public.vinilos');
    Route::get('/catalogo/coleccionables', [CatalogoPublicoController::class, 'memorabilia'])->name('public.coleccionables');
    Route::get('/catalogo/memorabilia', [CatalogoPublicoController::class, 'memorabilia'])->name('public.memorabilia');
    Route::get('/catalogo/adquisiciones-selectas', [CatalogoPublicoController::class, 'adquisiciones'])->name('public.adquisiciones');
    Route::get('/conoce-mas-de-nosotros', [CatalogoPublicoController::class, 'nosotros'])->name('public.nosotros');
    Route::get('/contacto', [CatalogoPublicoController::class, 'contacto'])->name('public.contacto');
    Route::post('/contacto', [CatalogoPublicoController::class, 'enviarMensajeContacto'])
        ->middleware('throttle:3,10')
        ->name('public.contacto.enviar');
    Route::get('/aviso-de-privacidad', [CatalogoPublicoController::class, 'privacidad'])->name('public.privacidad');
    Route::post('/api/envios/cotizar', [EnvioSimuladoController::class, 'cotizar'])->name('api.envios.cotizar');

    // Selector global síncrono de Sucursal Activa y Temporalidad (Público y Panel de Gestión)
    Route::post('/contexto/sucursal', [DashboardController::class, 'cambiarContexto'])->name('sucursal.cambiar');

    // Gestión de Carrito, Expiración de Reserva (5 min), Pasarela de Pago Simulada y Seguimiento de Paquete (Requiere Autenticación Obligatoria)
    Route::middleware('auth')->group(function (): void {
        Route::post('/carrito/agregar', [CheckoutSimuladoController::class, 'agregar'])->name('carrito.agregar');
        Route::match(['patch', 'post'], '/carrito/actualizar/{varianteSkuId}', [CheckoutSimuladoController::class, 'actualizarCantidad'])->name('carrito.actualizar');
        Route::delete('/carrito/remover/{varianteSkuId}', [CheckoutSimuladoController::class, 'remover'])->name('carrito.remover');
        Route::post('/carrito/expirar', [CheckoutSimuladoController::class, 'expirarReservas'])->name('carrito.expirar');
        Route::get('/checkout', [CheckoutSimuladoController::class, 'checkout'])->name('checkout.index');
        Route::post('/checkout/pagar', [CheckoutSimuladoController::class, 'procesarPago'])->name('checkout.pagar');
        Route::get('/checkout/confirmacion/{pedido}', [CheckoutSimuladoController::class, 'confirmacion'])->name('checkout.confirmacion');
        Route::post('/checkout/pedidos/{pedido}/simular-envio', [CheckoutSimuladoController::class, 'simularAvanceEnvio'])->name('checkout.simular-envio');
        Route::post('/checkout/pedidos/{pedido}/devoluciones', [CheckoutSimuladoController::class, 'solicitarDevolucion'])->name('cliente.devoluciones.store');
    });
});

// Fallback de archivos públicos sin sesión ni conexión a base de datos (evita picos de conexiones MySQL al cargar imágenes)
Route::get('/storage/{path}', [CheckoutSimuladoController::class, 'servirArchivoPublico'])
    ->where('path', '.*')
    ->withoutMiddleware(['web'])
    ->name('storage.public.fallback');

// =========================================================================
// 2. Rutas de Invitados (Autenticación y Recuperación de Contraseña)
// =========================================================================
// POST /login, POST /register y las rutas de recuperación (/forgot-password y /reset-password/*)
// están disponibles directamente sin bloqueo por middleware guest cuando el usuario abre el enlace
// desde Gmail en una pestaña nueva mientras otra pestaña tiene sesión activa.
Route::post('/login', [LoginController::class, 'login']);
Route::post('/register', [RegisterController::class, 'register']);

// Recuperación de contraseña vía correo electrónico con token temporal (60 min)
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');

// Restablecimiento de contraseña mediante código temporal de 6 dígitos (con throttle anti fuerza bruta)
Route::get('/reset-password/{token?}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:5,10')
    ->name('password.update');

Route::middleware('guest')->group(function (): void {
    // Portal público de clientes: /login y /register
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');

    // Registro público de clientes (rol 'cliente' por defecto)
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');

    // Portal exclusivo para personal interno: /admin/login
    Route::get('/admin/login', [LoginController::class, 'showAdminLoginForm'])->name('admin.login');
});

// =========================================================================
// 3. Rutas Autenticadas Comunes (Cierre de Sesión y Perfil de Usuario)
// =========================================================================
Route::middleware('auth')->group(function (): void {
    // Cierre de sesión seguro
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Administración de cuenta y perfil
    Route::prefix('profile')->group(function (): void {
        Route::get('/', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    });

    // Alias en español /perfil para acceso directo desde el header de cliente
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('cliente.perfil');

    // Rutas centrales /panel y /dashboard que redirigen inteligentemente al panel operativo correspondiente según el rol
    // conservando el parámetro `_tab` de aislamiento de pestaña sin lanzar 403.
    $redireccionPanelPorRol = function (Request $request) {
        /** @var Usuario|null $user */
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $destino = $user->rutaPanelPorRol();
        $tabId = (string) ($request->attributes->get('archivum_resolved_tab_id')
            ?: $request->query('_tab')
            ?: IsolateTabSession::resolveTabId($request)
            ?: '');

        if ($tabId !== '') {
            $destino = IsolateTabSession::appendTabQueryToUrl($destino, $tabId);
        }

        return redirect()->to($destino);
    };

    Route::get('/panel', $redireccionPanelPorRol)->name('panel.redirect');
    Route::get('/dashboard', $redireccionPanelPorRol)->name('dashboard');
});

// =========================================================================
// 4. Módulos y Portales Protegidos por Rol (5 Roles de Negocio)
// =========================================================================

// Panel General Backoffice /admin: Lista blanca estricta de roles autorizados (administrador, gerente, encargado, ventas, almacen, compras).
// Cualquier otro rol nuevo o no reconocido recibe 403 Forbidden.
Route::prefix('admin')
    ->middleware(['auth', 'rol:administrador,gerente,encargado,ventas,almacen,compras'])
    ->group(function (): void {
        // Dashboard General y Reportes Monetarios / Exportación: Acceso EXCLUSIVO para Administrador
        Route::middleware('rol:administrador')->group(function (): void {
            Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
            Route::get('/reportes', [ReporteController::class, 'index'])->name('admin.reportes');
            Route::get('/reportes/exportar/csv', [ReporteController::class, 'exportarCsv'])->name('admin.reportes.csv');
            Route::get('/reportes/exportar/ventas-csv', [ReporteController::class, 'exportarVentasCsv'])->name('admin.reportes.ventas.csv');
            Route::get('/reportes/exportar/pdf', [ReporteController::class, 'exportarPdf'])->name('admin.reportes.pdf');
        });

        // Estado Técnico de Terminal Operativa (solo roles de la lista blanca de personal)
        Route::get('/terminal', [DashboardController::class, 'terminal'])->name('admin.terminal');

        // Gestión de Productos: Altas, Bajas, Edición y Catálogo Maestro (Administrador, Gerente, Almacén y Compras; denegado a Ventas)
        Route::middleware(['rol:administrador,gerente,almacen,compras', 'sucursal.acceso'])->group(function (): void {
            Route::prefix('productos')->group(function (): void {
                Route::get('/', [ProductoController::class, 'index'])->name('admin.productos.index');
                Route::get('/plantilla-excel', [ProductoController::class, 'descargarPlantillaExcel'])->name('admin.productos.plantilla-excel');
                Route::get('/plantilla-csv', [ProductoController::class, 'descargarPlantillaCsv'])->name('admin.productos.plantilla-csv');
                Route::post('/importar', [ProductoController::class, 'importarCsv'])->name('admin.productos.importar');
                Route::get('/crear', [ProductoController::class, 'create'])->name('admin.productos.create');
                Route::get('/alta', [ProductoController::class, 'create'])->name('admin.productos.alta');
                Route::post('/', [ProductoController::class, 'store'])->name('admin.productos.store');
                Route::get('/{producto}/editar', [ProductoController::class, 'edit'])->name('admin.productos.edit');
                Route::put('/{producto}', [ProductoController::class, 'update'])->name('admin.productos.update');
                Route::match(['patch', 'post'], '/{producto}/precio', [ProductoController::class, 'actualizarPrecio'])->name('admin.productos.actualizar-precio');
                Route::patch('/{producto}/toggle-estado', [ProductoController::class, 'toggleEstado'])->name('admin.productos.toggle-estado');
                Route::post('/{producto}/baja', [ProductoController::class, 'baja'])->name('admin.productos.baja');
                Route::post('/{producto}/reactivar', [ProductoController::class, 'reactivar'])->name('admin.productos.reactivar');
                Route::post('/{producto}/imagen', [ProductoController::class, 'actualizarImagen'])->name('admin.productos.actualizar-imagen');
                Route::delete('/{producto}', [ProductoController::class, 'destroy'])->name('admin.productos.destroy');
            });
            Route::get('/catalogo-productos', [ProductoController::class, 'index'])->name('admin.productos');
        });

        Route::middleware(['rol:administrador,gerente', 'sucursal.acceso'])->group(function (): void {
            Route::get('/bajas', [BajasController::class, 'index'])->name('admin.bajas.index');
            Route::post('/bajas/{tipo}/{id}/reactivar', [BajasController::class, 'reactivar'])->name('admin.bajas.reactivar');
        });

        // Inventario Unificado (Permitido: Administrador, Gerente, Almacén, Compras; Denegado: Ventas)
        Route::middleware(['rol:administrador,gerente,almacen,compras', 'sucursal.acceso'])->group(function (): void {
            Route::get('/inventario', [InventarioController::class, 'index'])->name('admin.inventario');
        });

        // Ajustes, Recepciones, Transferencias y Envíos (Permitido: Administrador, Gerente, Almacén; Denegado: Ventas y Compras)
        Route::middleware(['rol:administrador,gerente,almacen', 'sucursal.acceso'])->group(function (): void {
            Route::get('/ajustes', [InventarioController::class, 'movimientos'])->name('admin.ajustes');
            Route::get('/recepciones', [InventarioController::class, 'movimientos'])->name('admin.recepciones');
            Route::get('/transferencias', [InventarioController::class, 'transferencias'])->name('admin.transferencias');
            Route::get('/envios', [InventarioController::class, 'envios'])->name('admin.envios');
        });

        // Administración de Ventas, Devoluciones y Bandeja de Mensajes (Permitido: Administrador, Gerente, Ventas; Denegado: Almacén y Compras)
        Route::middleware(['rol:administrador,gerente,ventas', 'sucursal.acceso'])->group(function (): void {
            Route::get('/ventas', [VentasController::class, 'pedidos'])->name('admin.ventas');
            Route::get('/devoluciones', [VentasController::class, 'devoluciones'])->name('admin.devoluciones');
            Route::get('/mensajes', [MensajeContactoController::class, 'index'])->name('admin.mensajes');
            Route::patch('/mensajes/{mensaje}/estatus', [MensajeContactoController::class, 'actualizarEstatus'])->name('admin.mensajes.estatus');
        });

        // Proveedores y Órdenes de Compra desde el prefijo /admin (Permitido: Administrador, Gerente, Compras; Denegado: Ventas y Almacén)
        Route::middleware(['rol:administrador,gerente,compras', 'sucursal.acceso'])->group(function (): void {
            Route::get('/proveedores', [ComprasController::class, 'proveedores'])->name('admin.proveedores');
            Route::get('/ordenes-compra', [ComprasController::class, 'ordenes'])->name('admin.ordenes');
        });

        // Gestión de Cuentas de Empleados (Administrador: global; Gerente: solo su sucursal)
        Route::middleware(['rol:administrador,gerente', 'sucursal.acceso'])->group(function (): void {
            Route::prefix('empleados')->group(function (): void {
                Route::get('/', [EmpleadoController::class, 'index'])->name('admin.empleados.index');
                Route::get('/crear', [EmpleadoController::class, 'create'])->name('admin.empleados.create');
                Route::get('/alta', [EmpleadoController::class, 'create'])->name('admin.empleados.alta');
                Route::get('/baja', [EmpleadoController::class, 'index'])->name('admin.empleados.baja');
                Route::post('/', [EmpleadoController::class, 'store'])->name('admin.empleados.store');
                Route::get('/{empleado}/editar', [EmpleadoController::class, 'edit'])->name('admin.empleados.edit');
                Route::put('/{empleado}', [EmpleadoController::class, 'update'])->name('admin.empleados.update');
                Route::delete('/{empleado}', [EmpleadoController::class, 'destroy'])->name('admin.empleados.destroy');
            });

            // Alias para compatibilidad de rutas de usuarios administrativos
            Route::get('/usuarios', [EmpleadoController::class, 'index'])->name('admin.usuarios');
        });

        // Áreas exclusivas de Administrador: Sucursales, Bitácoras y Roles
        Route::middleware('rol:administrador')->group(function (): void {
            // Bitácora del Sistema (soporta /admin/bitacora y /admin/bitacoras)
            Route::get('/bitacoras', [BitacoraController::class, 'index'])->name('admin.bitacoras');
            Route::get('/bitacora', [BitacoraController::class, 'index'])->name('admin.bitacora');

            // Gestión de Sucursales y Sedes
            Route::get('/sucursales', [SucursalController::class, 'index'])->name('admin.sucursales');
            Route::post('/sucursales', [SucursalController::class, 'store'])->name('admin.sucursales.store');
            Route::patch('/sucursales/{sucursal}/toggle', [SucursalController::class, 'toggle'])->name('admin.sucursales.toggle');

            // Roles y Permisos del Sistema
            Route::get('/roles', [RolController::class, 'index'])->name('admin.roles');
        });
    });

// Rol 2: VENTAS (Confirmar/cancelar pedidos, registrar pagos, devoluciones, precios y promociones — Permitido: Administrador, Gerente, Ventas)
Route::prefix('ventas')
    ->middleware(['auth', 'rol:ventas,administrador,gerente', 'sucursal.acceso'])
    ->group(function (): void {
        Route::get('/', [VentasController::class, 'pedidos'])->name('ventas.dashboard');
        Route::get('/pedidos', [VentasController::class, 'pedidos'])->name('ventas.pedidos');
        Route::get('/pedidos/{pedido}', [VentasController::class, 'show'])->name('ventas.pedidos.show');
        Route::patch('/pedidos/{pedido}/estatus', [VentasController::class, 'actualizarEstatus'])->name('ventas.pedidos.estatus');
        Route::get('/pagos', [VentasController::class, 'pagos'])->name('ventas.pagos');
        Route::get('/promociones', [VentasController::class, 'promociones'])->name('ventas.promociones');
        Route::post('/promociones', [VentasController::class, 'storePromocion'])->name('ventas.promociones.store');
        Route::get('/devoluciones', [VentasController::class, 'devoluciones'])->name('ventas.devoluciones');
        Route::post('/devoluciones/{devolucion}/dictaminar', [VentasController::class, 'dictaminarDevolucion'])->name('ventas.devoluciones.dictaminar');
        Route::post('/devoluciones/{devolucion}/recepcion', [VentasController::class, 'procesarRecepcionDevolucion'])->name('ventas.devoluciones.recepcion');
    });

// Rol 3: ALMACÉN (Inventario Unificado: Administrador, Gerente, Almacén, Compras; Ajustes/Recepciones/Transferencias/Envíos: solo Administrador, Gerente, Almacén)
Route::prefix('almacen')
    ->middleware(['auth', 'rol:almacen,encargado,administrador,gerente,compras', 'sucursal.acceso'])
    ->group(function (): void {
        Route::get('/', [InventarioController::class, 'index'])->name('almacen.dashboard');
    });

Route::prefix('almacen')
    ->middleware(['auth', 'rol:almacen,encargado,administrador,gerente', 'sucursal.acceso'])
    ->group(function (): void {
        Route::get('/envios', [InventarioController::class, 'envios'])->name('almacen.envios');
        Route::post('/envios/{envio}/avanzar', [InventarioController::class, 'avanzarEstadoEnvio'])->name('almacen.envios.avanzar');
        Route::get('/transferencias', [InventarioController::class, 'transferencias'])->name('almacen.transferencias');
        Route::post('/transferencias', [InventarioController::class, 'registrarTransferencia'])->name('almacen.transferencias.store');
        Route::post('/transferencias/{movimiento}/confirmar', [InventarioController::class, 'confirmarTransferencia'])->name('almacen.transferencias.confirmar');
        Route::get('/recepciones', [InventarioController::class, 'movimientos'])->name('almacen.recepciones');
        Route::get('/ajustes', [InventarioController::class, 'movimientos'])->name('almacen.ajustes');
        Route::post('/ajustes', [InventarioController::class, 'registrarAjuste'])->name('almacen.ajustes.store');
    });

// Rol 4: COMPRAS (Proveedores, Órdenes de Compra y Catálogo/SKUs — Permitido: Administrador, Gerente, Compras; Denegado: Ventas y Almacén)
Route::prefix('compras')
    ->middleware(['auth', 'rol:compras,administrador,gerente', 'sucursal.acceso'])
    ->group(function (): void {
        Route::get('/', [ComprasController::class, 'ordenes'])->name('compras.dashboard');
        Route::get('/proveedores', [ComprasController::class, 'proveedores'])->name('compras.proveedores');
        Route::post('/proveedores', [ComprasController::class, 'storeProveedor'])->name('compras.proveedores.store');
        Route::put('/proveedores/{proveedor}', [ComprasController::class, 'updateProveedor'])->name('compras.proveedores.update');
        Route::patch('/proveedores/{proveedor}/toggle', [ComprasController::class, 'toggleProveedor'])->name('compras.proveedores.toggle');

        Route::get('/ordenes', [ComprasController::class, 'ordenes'])->name('compras.ordenes');
        Route::post('/ordenes/recepcionar', [ComprasController::class, 'recepcionar'])->name('compras.ordenes.recepcionar');
        Route::get('/productos', [ComprasController::class, 'productos'])->name('compras.productos');
        Route::post('/productos', [ComprasController::class, 'storeProducto'])->name('compras.productos.store');
        Route::match(['patch', 'post'], '/productos/{producto}/precio', [ProductoController::class, 'actualizarPrecio'])->name('compras.productos.actualizar-precio');
        Route::post('/productos/{producto}/imagen', [ComprasController::class, 'actualizarImagen'])->name('compras.productos.actualizar-imagen');
        Route::get('/productos/plantilla-csv', [ComprasController::class, 'descargarPlantillaCsv'])->name('compras.productos.plantilla-csv');
        Route::post('/productos/importar-csv', [ComprasController::class, 'importarCsv'])->name('compras.productos.importar-csv');
    });

// Rol 5: CLIENTE (Gestión de carrito personal, historial de pedidos propios y apartados con aislamiento estricto)
Route::prefix('mi-cuenta')
    ->middleware(['auth', 'rol:cliente'])
    ->group(function (): void {
        Route::get('/', [CheckoutSimuladoController::class, 'misPedidos'])->name('cliente.dashboard');
        Route::get('/pedidos', [CheckoutSimuladoController::class, 'misPedidos'])->name('cliente.pedidos');

        // Inspección de pedido propio con validación estricta de propiedad
        Route::get('/pedidos/{pedido}', [CheckoutSimuladoController::class, 'confirmacion'])
            ->name('cliente.pedidos.detalle')
            ->middleware('cliente.propietario:pedido');

        Route::post('/pedidos/{pedido}/devoluciones', [CheckoutSimuladoController::class, 'solicitarDevolucion'])
            ->name('mi-cuenta.devoluciones.store')
            ->middleware('cliente.propietario:pedido');

        // Carrito personal con validación estricta de propiedad
        Route::get('/carrito/{carrito}', [CheckoutSimuladoController::class, 'checkout'])
            ->name('cliente.carrito')
            ->middleware('cliente.propietario:carrito');
    });

// Alias /mis-pedidos para clientes autenticados
Route::get('/mis-pedidos', [CheckoutSimuladoController::class, 'misPedidos'])
    ->middleware(['auth', 'rol:cliente'])
    ->name('cliente.mis-pedidos');

// Cancelación transaccional de pedidos (Cliente dueño en estado pendiente, o Ventas/Admin antes de completarse)
Route::match(['patch', 'post'], '/pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])
    ->middleware('auth')
    ->name('pedidos.cancelar');

// =========================================================================
// 5. Endpoints JSON Protegidos para Actualización Dinámica vía fetch()
// =========================================================================
Route::prefix('api')->middleware('auth')->group(function (): void {
    Route::get('/pedidos/{pedido}/seguimiento-json', [PedidoController::class, 'estadoJson'])
        ->name('api.pedidos.seguimiento-json');
    Route::get('/pedidos/{pedido}/estado', [PedidoController::class, 'estadoJson'])
        ->name('api.pedidos.estado');

    Route::get('/inventario/stock-sucursal', [InventarioController::class, 'resumenSucursalJson'])
        ->name('api.inventario.stock-sucursal');
    Route::get('/inventario/resumen-sucursal', [InventarioController::class, 'resumenSucursalJson'])
        ->name('api.inventario.resumen-sucursal');
});
