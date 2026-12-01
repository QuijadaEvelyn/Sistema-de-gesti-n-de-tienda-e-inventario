<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Catalogo;
use App\Models\Cliente;
use App\Models\DetallePedido;
use App\Models\Envio;
use App\Models\Existencia;
use App\Models\HistorialEnvio;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PiezaUnica;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\VarianteSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class RubricaObligatoriaArchivumTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuarioConRol(string $rolNombre, string $email): Usuario
    {
        $rol = Rol::firstOrCreate(['nombre' => $rolNombre]);

        $usuario = Usuario::create([
            'nombre' => 'Usuario '.ucfirst($rolNombre),
            'email' => $email,
            'password' => Hash::make('password123'),
            'activo' => true,
        ]);

        $usuario->roles()->syncWithoutDetaching([$rol->id]);

        return $usuario;
    }

    public function test_aviso_de_privacidad_publico_y_enlace_en_footers_globales(): void
    {
        $privacidadResponse = $this->get('/aviso-de-privacidad');

        $privacidadResponse->assertOk()
            ->assertSee('ARCHIVUM — Bibliotheca &amp; Discos', false)
            ->assertSee('Aviso de Privacidad Integral')
            ->assertSee('Ejercicio de Derechos ARCO');

        // Footer público enlaza a /aviso-de-privacidad
        $this->get('/')
            ->assertOk()
            ->assertSee(route('public.privacidad'), false);

        // Footer administrativo también enlaza a /aviso-de-privacidad
        $admin = $this->crearUsuarioConRol('administrador', 'admin.footer@test.com');

        $this->actingAs($admin)
            ->get(route('admin.inventario'))
            ->assertOk()
            ->assertSee(route('public.privacidad'), false);
    }

    public function test_catalogos_principales_usan_paginacion_de_diez_buscador_desactivacion_y_mensaje_vacio(): void
    {
        $admin = $this->crearUsuarioConRol('administrador', 'admin.cat@test.com');
        $catalogo = Catalogo::create([
            'nombre' => 'Libros',
            'tipo' => 'libro',
            'activo' => true,
        ]);

        // 1. Productos: 12 productos -> página 1 muestra 10, página 2 muestra 2
        for ($i = 1; $i <= 12; $i++) {
            $prod = Producto::create([
                'catalogo_id' => $catalogo->id,
                'nombre' => sprintf('Obra Catalogada %02d', $i),
                'descripcion' => 'Edición numerada',
                'precio' => 1500.00,
                'activo' => true,
            ]);
            VarianteSku::create([
                'producto_id' => $prod->id,
                'sku' => sprintf('SKU-CAT-%02d', $i),
                'descripcion' => 'MINT',
                'precio' => 1500.00,
                'activa' => true,
            ]);
        }

        $resProdPage1 = $this->actingAs($admin)->getJson(route('admin.productos.index'));
        $resProdPage1->assertOk()->assertJsonPath('data.per_page', 10)->assertJsonCount(10, 'data.data');

        $primerProducto = Producto::firstOrFail();
        $this->actingAs($admin)->post(route('admin.productos.baja', $primerProducto))->assertRedirect();
        $this->assertFalse($primerProducto->fresh()->activo);

        $this->actingAs($admin)
            ->get(route('admin.productos.index', ['buscar' => 'TERMINO-INEXISTENTE-XYZ']))
            ->assertOk()
            ->assertSee('No se encontraron productos registrados con el filtro seleccionado.');

        // 2. Sucursales: 12 sucursales -> paginate(10), toggle y mensaje vacío
        for ($i = 1; $i <= 12; $i++) {
            Sucursal::create([
                'nombre' => sprintf('Sucursal Prueba %02d', $i),
                'direccion' => 'Av. Reforma '.$i,
                'activa' => true,
            ]);
        }

        $resSucPage2 = $this->actingAs($admin)->get(route('admin.sucursales', ['page' => 2]));
        $resSucPage2->assertOk()
            ->assertSee('Sucursal Prueba 11')
            ->assertSee('Sucursal Prueba 12')
            ->assertDontSee('<div>Av. Reforma 1</div>', false);
        $this->assertSame(10, $resSucPage2->viewData('sucursales')->perPage());
        $this->assertCount(2, $resSucPage2->viewData('sucursales')->items());

        $primeraSucursal = Sucursal::orderBy('nombre')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.sucursales.toggle', $primeraSucursal))->assertRedirect();
        $this->assertFalse((bool) $primeraSucursal->fresh()->activa);

        $this->actingAs($admin)
            ->get(route('admin.sucursales', ['buscar' => 'SEDE-INEXISTENTE-XYZ']))
            ->assertOk()
            ->assertSee('No se encontraron sucursales registradas con los criterios de búsqueda o filtro seleccionados.');

        // 3. Proveedores: 12 proveedores -> paginate(10), toggle y mensaje vacío
        for ($i = 1; $i <= 12; $i++) {
            Proveedor::create([
                'nombre' => sprintf('Editorial Proveedora %02d', $i),
                'rfc' => sprintf('EPR2601%02dAA%d', $i, $i % 9),
                'activo' => true,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('compras.proveedores', ['page' => 2]))
            ->assertOk()
            ->assertSee('Editorial Proveedora 11')
            ->assertDontSee('Editorial Proveedora 01');

        $primerProveedor = Proveedor::orderBy('nombre')->firstOrFail();
        $this->actingAs($admin)->patch(route('compras.proveedores.toggle', $primerProveedor))->assertRedirect();
        $this->assertFalse($primerProveedor->fresh()->activo);

        $this->actingAs($admin)
            ->get(route('compras.proveedores', ['buscar' => 'PROVEEDOR-INEXISTENTE-XYZ']))
            ->assertOk()
            ->assertSee('No se encontraron proveedores con los criterios de búsqueda o filtro seleccionados.');

        // 4. Usuarios: 12 usuarios -> paginate(10), filtro, toggle y mensaje vacío
        for ($i = 1; $i <= 11; $i++) {
            $this->crearUsuarioConRol('ventas', "empleado.pag{$i}@test.com");
        }

        $resUsersJson = $this->actingAs($admin)->getJson(route('admin.usuarios'));
        $resUsersJson->assertOk()->assertJsonPath('data.per_page', 10)->assertJsonCount(10, 'data.data');

        $empleadoTarget = Usuario::where('email', 'empleado.pag1@test.com')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.empleados.destroy', $empleadoTarget))->assertRedirect();
        $this->assertFalse($empleadoTarget->fresh()->activo);

        $this->actingAs($admin)
            ->get(route('admin.usuarios', ['buscar' => 'USUARIO-INEXISTENTE-XYZ']))
            ->assertOk()
            ->assertSee('No se encontraron usuarios registrados con los criterios de búsqueda o filtro seleccionados.');
    }

    public function test_modulo_de_reportes_muestra_cinco_reportes_kpis_y_exporta_ventas_e_inventario_csv(): void
    {
        $admin = $this->crearUsuarioConRol('administrador', 'admin.rep5@test.com');
        $clienteUser = $this->crearUsuarioConRol('cliente', 'cliente.rep5@test.com');

        $cliente = Cliente::create([
            'usuario_id' => $clienteUser->id,
            'nombre' => 'Elena',
            'apellidos' => 'Coleccionista',
            'email' => $clienteUser->email,
        ]);

        $sucursal = Sucursal::create([
            'nombre' => 'Sede Bellas Artes',
            'direccion' => 'Av. Juárez 42',
            'ciudad' => 'CDMX',
            'activa' => true,
        ]);

        $catalogo = Catalogo::create([
            'nombre' => 'Discos',
            'tipo' => 'disco',
            'activo' => true,
        ]);

        $producto = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'Vinilo Kind of Blue 180g',
            'descripcion' => 'Edición audiófilo',
            'precio' => 2500.00,
            'activo' => true,
        ]);

        $variante = VarianteSku::create([
            'producto_id' => $producto->id,
            'sku' => 'VIN-KOB-180',
            'descripcion' => 'MINT 180g',
            'precio' => 2500.00,
            'activa' => true,
        ]);

        $existencia = Existencia::create([
            'variante_sku_id' => $variante->id,
            'sucursal_id' => $sucursal->id,
            'cantidad' => 5,
            'stock_minimo' => 2,
        ]);

        PiezaUnica::create([
            'existencia_id' => $existencia->id,
            'numero_serie' => 'SERIE-KOB-001',
            'certificado' => 'COA-KOB-001',
            'estado' => 'disponible',
        ]);

        // Proveedor + recepción de orden de compra
        $proveedor = Proveedor::create([
            'nombre' => 'Sony Classical Distribución',
            'rfc' => 'SCD900101AB1',
            'activo' => true,
        ]);

        MovimientoInventario::create([
            'existencia_id' => $existencia->id,
            'usuario_id' => $admin->id,
            'proveedor_id' => $proveedor->id,
            'tipo' => 'entrada',
            'cantidad' => 4,
            'motivo' => 'Recepcion de mercancia de proveedor: Sony Classical Distribución',
            'created_at' => now(),
        ]);

        // Pedido 1: Pagado (cuenta en Ventas por periodo y sucursal)
        $pedidoPagado = Pedido::create([
            'folio' => 'PED-OK-2026',
            'cliente_id' => $cliente->id,
            'estatus' => 'pagado',
            'subtotal' => 5000.00,
            'descuento' => 0.00,
            'total' => 5000.00,
        ]);
        DetallePedido::create([
            'pedido_id' => $pedidoPagado->id,
            'variante_sku_id' => $variante->id,
            'cantidad' => 2,
            'precio_unitario' => 2500.00,
            'subtotal' => 5000.00,
        ]);
        Pago::create([
            'pedido_id' => $pedidoPagado->id,
            'metodo' => 'tarjeta',
            'monto' => 5000.00,
            'estatus' => 'aprobado',
        ]);
        Envio::create([
            'pedido_id' => $pedidoPagado->id,
            'sucursal_id' => $sucursal->id,
            'paqueteria' => 'DHL Express',
            'numero_guia' => 'GUA-OK-001',
            'estado_actual' => 'en_preparacion',
            'estatus' => 'preparando',
        ]);
        MovimientoInventario::create([
            'existencia_id' => $existencia->id,
            'usuario_id' => $admin->id,
            'tipo' => 'salida',
            'cantidad' => 2,
            'motivo' => 'Salida definitiva por venta #PED-OK-2026',
            'referencia_type' => Pedido::class,
            'referencia_id' => $pedidoPagado->id,
            'created_at' => now(),
        ]);

        // Pedido 2: Se cancela con motivo y usuario responsable (genera reintegro y bitácora)
        $pedidoACancelar = Pedido::create([
            'folio' => 'PED-CANC-2026',
            'cliente_id' => $cliente->id,
            'estatus' => 'pagado',
            'subtotal' => 2500.00,
            'descuento' => 0.00,
            'total' => 2500.00,
        ]);
        DetallePedido::create([
            'pedido_id' => $pedidoACancelar->id,
            'variante_sku_id' => $variante->id,
            'cantidad' => 1,
            'precio_unitario' => 2500.00,
            'subtotal' => 2500.00,
        ]);
        Envio::create([
            'pedido_id' => $pedidoACancelar->id,
            'sucursal_id' => $sucursal->id,
            'paqueteria' => 'DHL Express',
            'numero_guia' => 'GUA-CANC-002',
            'estado_actual' => 'en_preparacion',
            'estatus' => 'preparando',
        ]);

        $this->actingAs($admin)->patch(route('pedidos.cancelar', $pedidoACancelar), [
            'motivo' => 'Solicitud expresa del cliente antes de envío',
        ])->assertRedirect();

        // Consultar vista de reportes
        $repResponse = $this->actingAs($admin)->get(route('admin.reportes'));
        $repResponse->assertOk()
            ->assertSee('Ventas por Periodo y Sucursal (Excluyendo Cancelados)')
            ->assertSee('Inventario Actual por Sucursal (Volumen y Piezas Únicas)')
            ->assertSee('Historial de Movimientos de Inventario (Entradas, Salidas y Reintegros por Cancelación)')
            ->assertSee('Órdenes de Compra y Recepciones por Proveedor')
            ->assertSee('Pedidos Cancelados con Motivo y Usuario Responsable')
            ->assertSee('Sony Classical Distribución')
            ->assertSee('PED-CANC-2026')
            ->assertSee('Solicitud expresa del cliente antes de envío')
            ->assertSee($admin->nombre)
            ->assertSee('REINTEGRO POR CANCELACIÓN');

        // Exportación CSV de Ventas (StreamedResponse): incluye PED-OK-2026 (5000.00) y excluye PED-CANC-2026
        $ventasCsvRes = $this->actingAs($admin)->get(route('admin.reportes.ventas.csv'));
        $ventasCsvRes->assertOk();
        $this->assertInstanceOf(StreamedResponse::class, $ventasCsvRes->baseResponse);
        $csvVentas = $ventasCsvRes->streamedContent();
        $this->assertStringContainsString('PED-OK-2026', $csvVentas);
        $this->assertStringContainsString('5000.00', $csvVentas);
        $this->assertStringNotContainsString('PED-CANC-2026', $csvVentas);

        // Exportación CSV de Inventario (StreamedResponse)
        $invCsvRes = $this->actingAs($admin)->get(route('admin.reportes.csv'));
        $invCsvRes->assertOk();
        $this->assertInstanceOf(StreamedResponse::class, $invCsvRes->baseResponse);
        $this->assertStringContainsString('VIN-KOB-180', $invCsvRes->streamedContent());
    }

    public function test_endpoints_json_protegidos_validan_autorizacion_y_estan_conectados_con_fetch(): void
    {
        $admin = $this->crearUsuarioConRol('administrador', 'admin.api@test.com');
        $duenoUser = $this->crearUsuarioConRol('cliente', 'dueno.api@test.com');
        $intrusoUser = $this->crearUsuarioConRol('cliente', 'intruso.api@test.com');

        $clienteDueno = Cliente::create([
            'usuario_id' => $duenoUser->id,
            'nombre' => 'Dueño',
            'apellidos' => 'Legítimo',
            'email' => $duenoUser->email,
        ]);
        Cliente::create([
            'usuario_id' => $intrusoUser->id,
            'nombre' => 'Cliente',
            'apellidos' => 'Ajeno',
            'email' => $intrusoUser->email,
        ]);

        $sucursal = Sucursal::create([
            'nombre' => 'Sede API Central',
            'direccion' => 'Centro',
            'activa' => true,
        ]);

        $pedido = Pedido::create([
            'folio' => 'PED-JSON-001',
            'cliente_id' => $clienteDueno->id,
            'estatus' => 'pagado',
            'subtotal' => 1800.00,
            'total' => 1800.00,
        ]);
        Envio::create([
            'pedido_id' => $pedido->id,
            'sucursal_id' => $sucursal->id,
            'paqueteria' => 'FedEx Blindado',
            'numero_guia' => 'GUA-JSON-777',
            'estado_actual' => 'en_transito',
            'estatus' => 'en_transito',
        ]);

        // 1. Invitado sin autenticar recibe 401 JSON
        $this->getJson(route('api.pedidos.seguimiento-json', $pedido))->assertStatus(401);
        $this->getJson(route('api.inventario.stock-sucursal'))->assertStatus(401);

        // 2. Cliente intruso recibe 403 en pedido ajeno y en stock de inventario administrativo
        $this->actingAs($intrusoUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertStatus(403);

        $this->actingAs($intrusoUser)
            ->getJson(route('api.inventario.stock-sucursal'))
            ->assertStatus(403);

        // 3. Cliente dueño recibe 200 con datos JSON del pedido, y la vista incluye fetch() al endpoint
        $this->actingAs($duenoUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('pedido.folio', 'PED-JSON-001')
            ->assertJsonPath('envio.numero_guia', 'GUA-JSON-777');

        $this->actingAs($duenoUser)
            ->get(route('checkout.confirmacion', $pedido))
            ->assertOk()
            ->assertSee(route('api.pedidos.seguimiento-json', $pedido), false)
            ->assertSee('fetch(endpoint', false);

        // 4. Administrador recibe 200 en /api/inventario/stock-sucursal y la vista incluye fetch()
        $this->actingAs($admin)
            ->getJson(route('api.inventario.stock-sucursal', ['sucursal_id' => $sucursal->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('sucursal.nombre', 'Sede API Central');

        $this->actingAs($admin)
            ->get(route('admin.inventario'))
            ->assertOk()
            ->assertSee(route('api.inventario.stock-sucursal'), false)
            ->assertSee('fetch(url.toString()', false);
    }

    public function test_avance_automatico_de_cuatro_etapas_por_tiempo_sin_duplicar_historial(): void
    {
        $this->freezeTime();

        $clienteUser = $this->crearUsuarioConRol('cliente', 'rastreo.vivo@test.com');
        $cliente = Cliente::create([
            'usuario_id' => $clienteUser->id,
            'nombre' => 'Elena',
            'apellidos' => 'Seguimiento',
            'email' => $clienteUser->email,
        ]);

        $sucursal = Sucursal::create([
            'nombre' => 'Sede Central Rastreo',
            'direccion' => 'Av. Juárez 1',
            'activa' => true,
        ]);

        $pedido = Pedido::create([
            'folio' => 'PED-LIVE-001',
            'cliente_id' => $cliente->id,
            'estatus' => 'pagado',
            'subtotal' => 1500.00,
            'total' => 1500.00,
        ]);

        $envio = Envio::create([
            'pedido_id' => $pedido->id,
            'sucursal_id' => $sucursal->id,
            'paqueteria' => 'Custodia Climatizada ARCHIVUM',
            'numero_guia' => 'GUA-LIVE-001',
            'estado_actual' => 'en_preparacion',
            'estatus' => 'preparando',
        ]);

        HistorialEnvio::create([
            'envio_id' => $envio->id,
            'estado' => 'en_preparacion',
            'ubicacion' => 'Sucursal Central Bellas Artes, CDMX',
            'descripcion' => 'Preparando Pedido: Verificación de calidad, certificado de autenticidad y preparación en almacén.',
            'created_at' => now(),
        ]);

        // La vista inicial incluye el polling cada 5s (5000ms), el botón "Actualizar Estado" y "Cancelar Pedido"
        $this->actingAs($clienteUser)
            ->get(route('checkout.confirmacion', $pedido))
            ->assertOk()
            ->assertSee('Actualizar Estado')
            ->assertSee('setInterval', false)
            ->assertSee('5000', false)
            ->assertSee('id="contenedor-cancelar-pedido"', false);

        // 0 a 20 segundos (t = 10s): Paso 1 (Preparando Pedido)
        $this->travel(10)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('envio.paso_actual', 1)
            ->assertJsonPath('envio.estado_actual', 'en_preparacion')
            ->assertJsonPath('envio.titulo_etapa', 'Preparando Pedido')
            ->assertJsonPath('pedido.estatus', 'pagado')
            ->assertJsonPath('pedido.puede_cancelarse', true)
            ->assertJsonPath('envio.eventos_registrados', 1);

        // 21 a 40 segundos (t = 25s): Paso 2 (Empaque Protegido), sin duplicar eventos al volver a consultar
        $this->travel(15)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('envio.paso_actual', 2)
            ->assertJsonPath('envio.estado_actual', 'en_transito')
            ->assertJsonPath('envio.titulo_etapa', 'Empaque Protegido')
            ->assertJsonPath('pedido.estatus', 'pagado')
            ->assertJsonPath('pedido.puede_cancelarse', true)
            ->assertJsonPath('envio.eventos_registrados', 2);

        $this->travel(3)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('envio.eventos_registrados', 2);
        $this->assertSame(2, HistorialEnvio::where('envio_id', $envio->id)->count());

        // 41 a 60 segundos (t = 45s): Paso 3 (En Camino -> pedido pasa a 'enviado' y ya NO puede cancelarse)
        $this->travel(17)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('envio.paso_actual', 3)
            ->assertJsonPath('envio.estado_actual', 'en_camino')
            ->assertJsonPath('envio.titulo_etapa', 'En Camino')
            ->assertJsonPath('pedido.estatus', 'enviado')
            ->assertJsonPath('pedido.puede_cancelarse', false)
            ->assertJsonPath('pedido.es_finalizado', false)
            ->assertJsonPath('envio.eventos_registrados', 3);

        $this->actingAs($clienteUser)
            ->patch(route('pedidos.cancelar', $pedido))
            ->assertForbidden();

        $this->actingAs($clienteUser)
            ->get(route('checkout.confirmacion', $pedido))
            ->assertOk()
            ->assertDontSee('id="contenedor-cancelar-pedido"', false);

        // Más de 60 segundos (t = 65s): Paso 4 (Entregado en Domicilio -> pedido pasa a 'entregado')
        $this->travel(20)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedido))
            ->assertOk()
            ->assertJsonPath('envio.paso_actual', 4)
            ->assertJsonPath('envio.estado_actual', 'entregado')
            ->assertJsonPath('envio.titulo_etapa', 'Entregado en Domicilio')
            ->assertJsonPath('pedido.estatus', 'entregado')
            ->assertJsonPath('pedido.puede_cancelarse', false)
            ->assertJsonPath('pedido.es_finalizado', true)
            ->assertJsonPath('envio.eventos_registrados', 4);

        $this->assertSame(4, HistorialEnvio::where('envio_id', $envio->id)->count());

        // Un pedido cancelado jamás avanza automáticamente aunque pasen >60 segundos
        $pedidoCancelado = Pedido::create([
            'folio' => 'PED-LIVE-CANC',
            'cliente_id' => $cliente->id,
            'estatus' => 'cancelado',
            'subtotal' => 900.00,
            'total' => 900.00,
        ]);
        Envio::create([
            'pedido_id' => $pedidoCancelado->id,
            'sucursal_id' => $sucursal->id,
            'paqueteria' => 'Custodia Climatizada ARCHIVUM',
            'numero_guia' => 'GUA-LIVE-CANC',
            'estado_actual' => 'en_preparacion',
            'estatus' => 'devuelto',
        ]);

        $this->travel(90)->seconds();
        $this->actingAs($clienteUser)
            ->getJson(route('api.pedidos.seguimiento-json', $pedidoCancelado))
            ->assertOk()
            ->assertJsonPath('pedido.estatus', 'cancelado')
            ->assertJsonPath('pedido.es_finalizado', true)
            ->assertJsonPath('envio.estado_actual', 'en_preparacion');
    }
}
