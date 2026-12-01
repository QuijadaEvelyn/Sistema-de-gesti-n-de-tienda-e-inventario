<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Envio;
use App\Models\Existencia;
use App\Models\HistorialEnvio;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PiezaUnica;
use App\Models\ReservaStock;
use App\Services\EnvioService;
use App\Services\InventarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PedidoController extends Controller
{
    public function __construct(
        protected InventarioService $inventarioService,
        protected EnvioService $envioService,
    ) {}

    /**
     * Devuelve en formato JSON el estado actualizado de un pedido y su envío con avance automático
     * basado en tiempo transcurrido y validación estricta de autorización.
     */
    public function estadoJson(Request $request, Pedido $pedido): JsonResponse
    {
        $usuario = $request->user();

        if (! $usuario) {
            return response()->json([
                'status' => 'unauthenticated',
                'message' => 'Autenticación requerida.',
            ], 401);
        }

        $autorizado = $usuario->esAdmin()
            || $usuario->esVentas()
            || $usuario->esAlmacen()
            || Gate::forUser($usuario)->allows('ver-pedido-propio', $pedido);

        if (! $autorizado) {
            return response()->json([
                'status' => 'error',
                'message' => 'No tienes autorización para consultar el estado de este pedido.',
            ], 403);
        }

        $this->envioService->sincronizarAvancePorTiempo($pedido);
        $pedido->refresh();
        $pedido->load([
            'envios.historial' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
            'pagos',
        ]);

        $envio = $pedido->envios->first();
        $estadoActualEnvio = (string) ($envio?->estado_actual ?? 'en_preparacion');

        $etapas = CheckoutSimuladoController::ETAPAS_RASTREO;
        $etapaInfo = $pedido->estatus === 'cancelado'
            ? ['paso' => 0, 'titulo' => 'Pedido Cancelado']
            : ($etapas[$estadoActualEnvio] ?? $etapas['en_preparacion']);

        $historialColeccion = $envio?->historial ?? collect();
        $ultimoEvento = $historialColeccion->last();
        $fechaBase = $envio?->created_at ?? $pedido->created_at ?? now();
        $segundosTranscurridos = max(0, (int) $fechaBase->diffInSeconds(now(), false));

        return response()->json([
            'status' => 'success',
            'pedido' => [
                'id' => $pedido->id,
                'folio' => $pedido->folio,
                'estatus' => $pedido->estatus,
                'total' => round((float) $pedido->total, 2),
                'puede_cancelarse' => $pedido->puedeCancelarse(),
                'es_finalizado' => in_array($pedido->estatus, ['entregado', 'cancelado'], true) || $estadoActualEnvio === 'entregado',
            ],
            'envio' => [
                'numero_guia' => $envio?->numero_guia ?? 'GUA-PENDIENTE',
                'paqueteria' => $envio?->paqueteria ?? 'Custodia Climatizada ARCHIVUM',
                'estado_actual' => $estadoActualEnvio,
                'titulo_etapa' => $etapaInfo['titulo'],
                'paso_actual' => $etapaInfo['paso'],
                'fecha_estimada_entrega' => $envio?->fecha_estimada_entrega?->format('d/m/Y') ?? now()->addDays(3)->format('d/m/Y'),
                'eventos_registrados' => $historialColeccion->count(),
                'ultimo_evento' => $ultimoEvento?->descripcion,
                'historial' => $historialColeccion->map(fn (HistorialEnvio $hito): array => [
                    'id' => $hito->id,
                    'estado' => $hito->estado,
                    'ubicacion' => $hito->ubicacion,
                    'descripcion' => $hito->descripcion,
                    'fecha' => $hito->created_at?->format('d/m/Y H:i:s') ?? now()->format('d/m/Y H:i:s'),
                ])->values()->all(),
            ],
            'segundos_transcurridos' => $segundosTranscurridos,
            'consultado_en' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Cancela un pedido respetando RBAC, bloqueo pesimista e integridad ACID:
     * reintegra existencias, libera piezas únicas/reservas, registra movimientos,
     * marca pagos/envíos asociados y guarda el evento en bitácora.
     */
    public function cancelar(Request $request, Pedido $pedido): RedirectResponse
    {
        $usuario = $request->user();

        if (! $usuario) {
            abort(401, 'No autenticado.');
        }

        $esAdminOVentas = $usuario->esAdmin() || $usuario->esVentas();
        $esClienteDueno = $pedido->cliente !== null
            && (int) $pedido->cliente->usuario_id === (int) $usuario->id;

        if (! $esAdminOVentas && ! $esClienteDueno) {
            abort(403, 'No tienes permisos para cancelar este pedido.');
        }

        if (! $pedido->puedeCancelarse()) {
            $mensaje = "El pedido {$pedido->folio} no puede cancelarse porque ya se encuentra en camino, entregado o cancelado.";

            if (! $esAdminOVentas) {
                abort(403, $mensaje);
            }

            return back()->with('error', $mensaje);
        }

        $validated = $request->validate([
            'motivo' => ['nullable', 'string', 'max:500'],
        ]);

        $motivoTexto = trim((string) ($validated['motivo'] ?? ''));
        $motivo = $motivoTexto !== ''
            ? $motivoTexto
            : ($esAdminOVentas ? 'Cancelación administrativa' : 'Cancelación solicitada por el cliente');

        $cancelado = DB::transaction(function () use ($pedido, $usuario, $esAdminOVentas, $motivo, $request): bool {
            /** @var Pedido $pedidoBloqueado */
            $pedidoBloqueado = Pedido::query()
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $pedidoBloqueado->puedeCancelarse()) {
                return false;
            }

            $estatusAnterior = $pedidoBloqueado->estatus;
            $sucursalId = $this->resolverSucursalDePedido($pedidoBloqueado);

            $reservasActivas = ReservaStock::query()
                ->where('pedido_id', $pedidoBloqueado->id)
                ->whereIn('estado', ['activa', 'confirmada'])
                ->with('existencia')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (ReservaStock $r): int => (int) ($r->existencia?->variante_sku_id ?? 0));

            $detalles = $pedidoBloqueado->detalles()->get();

            foreach ($detalles as $detalle) {
                $reservaDetalle = $reservasActivas->get((int) $detalle->variante_sku_id);

                /** @var Existencia|null $existencia */
                $existencia = $reservaDetalle
                    ? Existencia::query()->lockForUpdate()->find($reservaDetalle->existencia_id)
                    : Existencia::query()
                        ->where('variante_sku_id', $detalle->variante_sku_id)
                        ->where('sucursal_id', $sucursalId)
                        ->lockForUpdate()
                        ->first();

                if (! $existencia) {
                    $existencia = Existencia::create([
                        'variante_sku_id' => $detalle->variante_sku_id,
                        'sucursal_id' => $sucursalId,
                        'cantidad' => 0,
                        'stock_minimo' => 0,
                    ]);
                    $existencia = Existencia::query()->lockForUpdate()->findOrFail($existencia->id);
                }

                $cantidadReintegrar = (int) $detalle->cantidad;
                $existencia->cantidad += $cantidadReintegrar;
                $existencia->save();

                // Si el artículo cuenta con piezas únicas vinculadas, restablecerlas a 'disponible'.
                $piezasUnicas = PiezaUnica::query()
                    ->where('existencia_id', $existencia->id)
                    ->whereIn('estado', ['reservada', 'vendida'])
                    ->lockForUpdate()
                    ->limit($cantidadReintegrar)
                    ->get();

                foreach ($piezasUnicas as $pieza) {
                    $pieza->update(['estado' => 'disponible']);
                }

                MovimientoInventario::create([
                    'existencia_id' => $existencia->id,
                    'usuario_id' => $usuario->id,
                    'tipo' => 'entrada',
                    'cantidad' => abs($cantidadReintegrar),
                    'motivo' => "Reintegro por cancelación de pedido #{$pedidoBloqueado->folio}. Motivo: {$motivo}",
                    'referencia_type' => Pedido::class,
                    'referencia_id' => $pedidoBloqueado->id,
                    'created_at' => now(),
                ]);
            }

            // Limpiar/liberar todas las reservas de stock asociadas al pedido.
            ReservaStock::query()
                ->where('pedido_id', $pedidoBloqueado->id)
                ->whereIn('estado', ['activa', 'confirmada'])
                ->update([
                    'estado' => 'liberada',
                    'expira_en' => null,
                ]);

            $pedidoBloqueado->update(['estatus' => 'cancelado']);

            // Actualizar pagos asociados respetando los valores del ENUM ('pendiente','aprobado','rechazado','reembolsado').
            Pago::query()
                ->where('pedido_id', $pedidoBloqueado->id)
                ->where('estatus', 'pendiente')
                ->update(['estatus' => 'rechazado']);

            Pago::query()
                ->where('pedido_id', $pedidoBloqueado->id)
                ->where('estatus', 'aprobado')
                ->update(['estatus' => 'reembolsado']);

            // Actualizar envíos asociados no entregados respetando los ENUMs de envios.
            Envio::query()
                ->where('pedido_id', $pedidoBloqueado->id)
                ->where('estatus', '!=', 'entregado')
                ->update([
                    'estatus' => 'devuelto',
                    'estado_actual' => 'incidencia',
                ]);

            Bitacora::create([
                'usuario_id' => $usuario->id,
                'accion' => 'PEDIDO_CANCELADO',
                'tabla_afectada' => 'pedidos',
                'registro_id' => $pedidoBloqueado->id,
                'detalle' => [
                    'folio' => $pedidoBloqueado->folio,
                    'estatus_anterior' => $estatusAnterior,
                    'estatus_nuevo' => 'cancelado',
                    'motivo' => $motivo,
                    'rol_responsable' => $esAdminOVentas ? ($usuario->esAdmin() ? 'admin' : 'ventas') : 'cliente',
                    'fecha' => now()->toIso8601String(),
                ],
                'ip' => $request->ip() ?? '127.0.0.1',
                'created_at' => now(),
            ]);

            return true;
        });

        if (! $cancelado) {
            return back()->with('error', "El pedido {$pedido->folio} ya se encontraba completado o cancelado.");
        }

        return back()->with('status', "Pedido {$pedido->folio} cancelado exitosamente. El inventario fue reintegrado.");
    }

    /**
     * Determina la sucursal asociada al pedido a partir de reservas, envíos o movimientos previos.
     */
    protected function resolverSucursalDePedido(Pedido $pedido): int
    {
        $sucursalDesdeReserva = ReservaStock::query()
            ->where('pedido_id', $pedido->id)
            ->with('existencia')
            ->first()
            ?->existencia
            ?->sucursal_id;

        if ($sucursalDesdeReserva !== null) {
            return (int) $sucursalDesdeReserva;
        }

        $sucursalDesdeEnvio = Envio::query()
            ->where('pedido_id', $pedido->id)
            ->whereNotNull('sucursal_id')
            ->value('sucursal_id');

        if ($sucursalDesdeEnvio !== null) {
            return (int) $sucursalDesdeEnvio;
        }

        $sucursalDesdeMovimiento = MovimientoInventario::query()
            ->where('referencia_type', Pedido::class)
            ->where('referencia_id', $pedido->id)
            ->with('existencia')
            ->first()
            ?->existencia
            ?->sucursal_id;

        if ($sucursalDesdeMovimiento !== null) {
            return (int) $sucursalDesdeMovimiento;
        }

        return (int) $this->inventarioService->resolverSucursal()->id;
    }
}
