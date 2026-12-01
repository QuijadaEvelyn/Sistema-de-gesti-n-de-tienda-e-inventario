<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Catalogo;
use App\Models\Cliente;
use App\Models\DetallePedido;
use App\Models\Envio;
use App\Models\Existencia;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PiezaUnica;
use App\Models\Producto;
use App\Models\ReservaStock;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\VarianteSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancelarPedidoTest extends TestCase
{
    use RefreshDatabase;

    protected Sucursal $sucursal;

    protected VarianteSku $variante;

    protected Existencia $existencia;

    protected PiezaUnica $piezaUnica;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sucursal = Sucursal::create([
            'nombre' => 'Sucursal Central Bellas Artes',
            'direccion' => 'Av. Juárez 42, Centro Histórico',
            'activa' => true,
        ]);

        $catalogo = Catalogo::create([
            'nombre' => 'Discos',
            'tipo' => 'disco',
            'activo' => true,
        ]);

        $producto = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'Caifanes LP Edición Limitada',
            'precio' => 1500.00,
            'activo' => true,
        ]);

        $this->variante = VarianteSku::create([
            'producto_id' => $producto->id,
            'sku' => 'DISCO-CAI-001',
            'descripcion' => 'Vinilo 180g',
            'precio' => 1500.00,
            'activa' => true,
        ]);

        $this->existencia = Existencia::create([
            'variante_sku_id' => $this->variante->id,
            'sucursal_id' => $this->sucursal->id,
            'cantidad' => 2,
            'stock_minimo' => 1,
        ]);

        $this->piezaUnica = PiezaUnica::create([
            'existencia_id' => $this->existencia->id,
            'numero_serie' => 'COA-CAI-1988-01',
            'estado' => 'reservada',
        ]);
    }

    protected function crearPedidoConCliente(string $estatus = 'pendiente'): array
    {
        $usuarioCliente = Usuario::create([
            'nombre' => 'Cliente Prueba',
            'email' => 'cliente_'.uniqid().'@archivum.test',
            'password' => 'secret123',
            'activo' => true,
        ]);
        $usuarioCliente->asignarRol('cliente');

        $cliente = Cliente::create([
            'usuario_id' => $usuarioCliente->id,
            'nombre' => 'Cliente',
            'apellidos' => 'Prueba',
            'email' => $usuarioCliente->email,
        ]);

        $pedido = Pedido::create([
            'folio' => 'PED-TEST-'.strtoupper(uniqid()),
            'cliente_id' => $cliente->id,
            'estatus' => $estatus,
            'subtotal' => 3000.00,
            'descuento' => 0.00,
            'total' => 3000.00,
        ]);

        DetallePedido::create([
            'pedido_id' => $pedido->id,
            'variante_sku_id' => $this->variante->id,
            'cantidad' => 2,
            'precio_unitario' => 1500.00,
            'subtotal' => 3000.00,
        ]);

        $reserva = ReservaStock::create([
            'existencia_id' => $this->existencia->id,
            'pedido_id' => $pedido->id,
            'cantidad' => 2,
            'expira_en' => now()->addMinutes(15),
            'estado' => 'activa',
        ]);

        $pago = Pago::create([
            'pedido_id' => $pedido->id,
            'metodo' => 'transferencia',
            'monto' => 3000.00,
            'estatus' => $estatus === 'pagado' ? 'aprobado' : 'pendiente',
        ]);

        $envio = Envio::create([
            'pedido_id' => $pedido->id,
            'sucursal_id' => $this->sucursal->id,
            'estatus' => 'preparando',
            'estado_actual' => 'en_preparacion',
        ]);

        return [$usuarioCliente, $pedido, $reserva, $pago, $envio];
    }

    public function test_cliente_dueno_puede_cancelar_pedido_pendiente_y_reintegra_inventario(): void
    {
        [$usuarioCliente, $pedido, $reserva, $pago, $envio] = $this->crearPedidoConCliente('pendiente');

        $response = $this->actingAs($usuarioCliente)
            ->patch(route('pedidos.cancelar', $pedido));

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertSame('cancelado', $pedido->fresh()->estatus);
        $this->assertSame(4, $this->existencia->fresh()->cantidad);
        $this->assertSame('disponible', $this->piezaUnica->fresh()->estado);
        $this->assertSame('liberada', $reserva->fresh()->estado);
        $this->assertNull($reserva->fresh()->expira_en);
        $this->assertSame('rechazado', $pago->fresh()->estatus);
        $this->assertSame('devuelto', $envio->fresh()->estatus);

        $movimiento = MovimientoInventario::query()
            ->where('referencia_type', Pedido::class)
            ->where('referencia_id', $pedido->id)
            ->first();

        $this->assertNotNull($movimiento);
        $this->assertSame('entrada', $movimiento->tipo);
        $this->assertSame(2, $movimiento->cantidad);
        $this->assertSame($this->existencia->id, $movimiento->existencia_id);

        $bitacora = Bitacora::query()
            ->where('accion', 'PEDIDO_CANCELADO')
            ->where('tabla_afectada', 'pedidos')
            ->where('registro_id', $pedido->id)
            ->first();

        $this->assertNotNull($bitacora);
        $this->assertSame($usuarioCliente->id, $bitacora->usuario_id);
        $this->assertSame('cancelado', $bitacora->detalle['estatus_nuevo']);
    }

    public function test_cliente_no_puede_cancelar_pedido_en_camino_ni_pedido_ajeno(): void
    {
        [$usuarioCliente, $pedidoEnCamino, , , $envio] = $this->crearPedidoConCliente('pagado');
        $envio->update(['estado_actual' => 'en_camino']);

        $this->actingAs($usuarioCliente)
            ->patch(route('pedidos.cancelar', $pedidoEnCamino))
            ->assertForbidden();

        [, $pedidoOtro] = $this->crearPedidoConCliente('pendiente');

        $this->actingAs($usuarioCliente)
            ->patch(route('pedidos.cancelar', $pedidoOtro))
            ->assertForbidden();
    }

    public function test_ventas_y_admin_pueden_cancelar_pedido_pagado_con_motivo_opcional(): void
    {
        $usuarioVentas = Usuario::create([
            'nombre' => 'Ejecutivo Ventas',
            'email' => 'ventas@archivum.test',
            'password' => 'secret123',
            'activo' => true,
        ]);
        $usuarioVentas->asignarRol('ventas');

        [, $pedido, $reserva, $pago] = $this->crearPedidoConCliente('pagado');
        $this->piezaUnica->update(['estado' => 'vendida']);
        $reserva->update(['estado' => 'confirmada', 'expira_en' => null]);

        $response = $this->actingAs($usuarioVentas)
            ->patch(route('pedidos.cancelar', $pedido), [
                'motivo' => 'Cliente solicitó cancelación antes de despacho',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertSame('cancelado', $pedido->fresh()->estatus);
        $this->assertSame(4, $this->existencia->fresh()->cantidad);
        $this->assertSame('disponible', $this->piezaUnica->fresh()->estado);
        $this->assertSame('liberada', $reserva->fresh()->estado);
        $this->assertSame('reembolsado', $pago->fresh()->estatus);

        $bitacora = Bitacora::query()
            ->where('accion', 'PEDIDO_CANCELADO')
            ->where('registro_id', $pedido->id)
            ->first();

        $this->assertNotNull($bitacora);
        $this->assertSame('Cliente solicitó cancelación antes de despacho', $bitacora->detalle['motivo']);
    }

    public function test_no_se_puede_cancelar_pedido_entregado_ni_ya_cancelado(): void
    {
        $admin = Usuario::create([
            'nombre' => 'Admin Archivum',
            'email' => 'admin@archivum.test',
            'password' => 'secret123',
            'activo' => true,
        ]);
        $admin->asignarRol('administrador');

        [, $pedidoEntregado] = $this->crearPedidoConCliente('entregado');

        $this->actingAs($admin)
            ->patch(route('pedidos.cancelar', $pedidoEntregado))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('entregado', $pedidoEntregado->fresh()->estatus);
        $this->assertSame(2, $this->existencia->fresh()->cantidad);
    }

    public function test_usuario_sin_permisos_recibe_403(): void
    {
        $almacen = Usuario::create([
            'nombre' => 'Almacenista',
            'email' => 'almacen@archivum.test',
            'password' => 'secret123',
            'activo' => true,
        ]);
        $almacen->asignarRol('almacen');

        [, $pedido] = $this->crearPedidoConCliente('pendiente');

        $this->actingAs($almacen)
            ->patch(route('pedidos.cancelar', $pedido))
            ->assertForbidden();
    }
}
