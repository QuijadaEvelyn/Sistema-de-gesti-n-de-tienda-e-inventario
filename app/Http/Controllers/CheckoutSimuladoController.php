<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Carrito;
use App\Models\CarritoItem;
use App\Models\Cliente;
use App\Models\DetalleEnvio;
use App\Models\DetallePago;
use App\Models\DetallePedido;
use App\Models\Devolucion;
use App\Models\Direccion;
use App\Models\Envio;
use App\Models\Existencia;
use App\Models\HistorialEnvio;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PiezaUnica;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\ReservaStock;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\VarianteSku;
use App\Services\DevolucionService;
use App\Services\EnvioService;
use App\Services\PreventaService;
use App\Services\PromocionDescuentoService;
use App\Services\ReservaService;
use App\Services\SucursalTenantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CheckoutSimuladoController extends Controller
{
    /**
     * DuraciÃ³n estricta del temporizador de reserva temporal para Piezas Ãšnicas en carrito (5 minutos).
     */
    public const MINUTOS_EXPIRACION_RESERVA = 5;

    /**
     * Vigencia en el carrito para Productos Comunes / Regulares con stock > 1 (7 dÃ­as / 1 semana).
     */
    public const DIAS_VIGENCIA_PRODUCTO_COMUN = 7;

    /**
     * Etapas del rastreo interactivo de paquete de ARCHIVUM.
     *
     * @var array<string, array{paso: int, titulo: string, ubicacion: string, descripcion: string, icono: string}>
     */
    public const ETAPAS_RASTREO = [
        'en_preparacion' => [
            'paso' => 1,
            'titulo' => 'Preparando Pedido',
            'ubicacion' => 'Sucursal Central Bellas Artes, CDMX',
            'descripcion' => 'Preparando Pedido: VerificaciÃ³n de calidad, certificado de autenticidad y preparaciÃ³n en almacÃ©n.',
            'icono' => 'inventory_2',
        ],
        'en_transito' => [
            'paso' => 2,
            'titulo' => 'Empaque Protegido',
            'ubicacion' => 'Centro de Empaque ARCHIVUM, CDMX',
            'descripcion' => 'Empaque Protegido: Embalaje de alta protecciÃ³n con sello de seguridad e inspecciÃ³n fÃ­sica completada.',
            'icono' => 'verified',
        ],
        'en_camino' => [
            'paso' => 3,
            'titulo' => 'En Camino',
            'ubicacion' => 'Unidad de EnvÃ­o en Ruta',
            'descripcion' => 'En Camino: Traslado monitoreado hacia la direcciÃ³n de entrega indicada en tu pedido.',
            'icono' => 'local_shipping',
        ],
        'entregado' => [
            'paso' => 4,
            'titulo' => 'Entregado en Domicilio',
            'ubicacion' => 'Domicilio del Cliente',
            'descripcion' => 'Entregado en Domicilio: RecepciÃ³n confirmada con entrega de tu producto y Certificado de Autenticidad.',
            'icono' => 'where_to_vote',
        ],
    ];

    /**
     * Libera automÃ¡ticamente cualquier reserva de stock cuyo tiempo de vigencia haya expirado
     * (5 minutos para Piezas Ãšnicas, 7 dÃ­as para Productos Comunes), retornando las cantidades
     * a la tabla `existencias` y eliminando del carrito Ãºnicamente los artÃ­culos vencidos
     * sin afectar los productos comunes vigentes.
     */
    public static function liberarReservasExpiradas(): int
    {
        // [SAFE_LIBERAR_MULTITENANT]
        try {
            if (! Schema::hasTable('reservas_stock') || ! Schema::hasTable('existencias')) {
                return 0;
            }

            $liberadas = app(ReservaService::class)->liberarReservasVencidas();

            // Sincronizar la sesiÃ³n actual conservando intactos los artÃ­culos cuyas reservas siguen activas
            /** @var list<int> $idsReservasSesion */
            $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
            /** @var array<int|string, int> $carritoActual */
            $carritoActual = (array) session('carrito_archivum', []);

            if (! empty($idsReservasSesion)) {
                $reservasSesion = collect();
                $sucursalesRes = SucursalTenantService::obtenerSucursalesActivasConBd();

                if ($sucursalesRes->isEmpty()) {
                    $reservasSesion = ReservaStock::with('existencia')
                        ->whereIn('id', $idsReservasSesion)
                        ->get();
                } else {
                    foreach ($sucursalesRes as $sucRes) {
                        try {
                            $connName = SucursalTenantService::obtenerNombreConexion($sucRes);
                            $encontradas = ReservaStock::on($connName)
                                ->with('existencia')
                                ->whereIn('id', $idsReservasSesion)
                                ->get();
                            foreach ($encontradas as $itemRes) {
                                $reservasSesion->push($itemRes);
                            }
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                }

                $reservasActivas = $reservasSesion->where('estado', 'activa');
                $reservasExpiradas = $reservasSesion->whereIn('estado', ['expirada', 'liberada']);

                if ($reservasActivas->isEmpty()) {
                    session()->forget(['carrito_archivum', 'carrito_reservas_ids', 'carrito_expira_en']);
                    if ($reservasExpiradas->isNotEmpty()) {
                        session()->flash(
                            'warning',
                            'El tiempo de reserva de tus productos reservados ha expirado por inactividad y fueron devueltos al catÃ¡logo.'
                        );
                    }
                } elseif ($reservasActivas->count() < count($idsReservasSesion) || $reservasExpiradas->isNotEmpty()) {
                    $nuevoMapa = [];
                    $nuevosIds = [];
                    $expiraUnicaMasReciente = null;

                    foreach ($reservasActivas as $resActiva) {
                        if ($resActiva->existencia) {
                            $varId = (int) $resActiva->existencia->variante_sku_id;
                            $nuevoMapa[$varId] = ($nuevoMapa[$varId] ?? 0) + (int) $resActiva->cantidad;
                            $nuevosIds[] = (int) $resActiva->id;

                            // Si la reserva activa vence en <= 15 minutos, corresponde a una Pieza Ãšnica (5 min)
                            if ($resActiva->expira_en instanceof Carbon && $resActiva->expira_en->lte(now()->addMinutes(15))) {
                                if ($expiraUnicaMasReciente === null || $resActiva->expira_en->gt($expiraUnicaMasReciente)) {
                                    $expiraUnicaMasReciente = $resActiva->expira_en;
                                }
                            }
                        }
                    }

                    session([
                        'carrito_archivum' => $nuevoMapa,
                        'carrito_reservas_ids' => array_values(array_unique($nuevosIds)),
                    ]);

                    if ($expiraUnicaMasReciente !== null) {
                        session(['carrito_expira_en' => $expiraUnicaMasReciente->toIso8601String()]);
                    } else {
                        session()->forget('carrito_expira_en');
                    }

                    if ($reservasExpiradas->isNotEmpty()) {
                        session()->flash(
                            'warning',
                            'El temporizador de 5 minutos para tus Piezas Ãšnicas ha expirado. Las piezas Ãºnicas regresaron al catÃ¡logo, mientras que tus productos regulares se conservan guardados por 7 dÃ­as.'
                        );
                    }
                }
            } elseif (! empty($carritoActual)) {
                $expiraSesionStr = session('carrito_expira_en');
                if (is_string($expiraSesionStr) && Carbon::parse($expiraSesionStr)->lte(now())) {
                    // Si no habÃ­a IDs de reserva pero expirÃ³ el timestamp de piezas Ãºnicas, retirar solo piezas Ãºnicas
                    $variantesEnSesion = VarianteSku::with(['producto.coleccionable', 'existencias'])
                        ->whereIn('id', array_map('intval', array_keys($carritoActual)))
                        ->get();

                    foreach ($variantesEnSesion as $varSesion) {
                        $cant = (int) ($carritoActual[$varSesion->id] ?? 0);
                        if (self::esVariantePiezaUnica($varSesion, $cant)) {
                            unset($carritoActual[$varSesion->id]);
                        }
                    }

                    session()->forget('carrito_expira_en');
                    if (empty($carritoActual)) {
                        session()->forget(['carrito_archivum', 'carrito_reservas_ids']);
                    } else {
                        session(['carrito_archivum' => $carritoActual]);
                    }
                }
            }

            return $liberadas;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Determina si una variante SKU corresponde a una Pieza Ãšnica (registro en `piezas_unicas`,
     * marcada como `edicion_limitada`, o pieza con stock total igual a 1).
     * Las Piezas Ãšnicas tienen reserva temporal de 5 minutos; los Productos Comunes tienen vigencia de 7 dÃ­as.
     */
    public static function esVariantePiezaUnica(VarianteSku $variante, int $cantidadReservadaEnCarrito = 0): bool
    {
        if (self::obtenerPiezaUnicaDeVariante((int) $variante->id) !== null) {
            return true;
        }

        $producto = $variante->relationLoaded('producto')
            ? $variante->producto
            : $variante->producto()->with('coleccionable')->first();

        if ($producto !== null) {
            $coleccionable = $producto->relationLoaded('coleccionable')
                ? $producto->coleccionable
                : $producto->coleccionable()->first();

            if ((bool) ($coleccionable?->edicion_limitada ?? false)) {
                return true;
            }
        }

        if ($producto !== null && (! $variante->relationLoaded('existencias') || $variante->existencias->isEmpty())) {
            SucursalTenantService::hidratarExistenciasConsolidadas([$producto]);
            $varHidUnica = $producto->variantesSku?->firstWhere('id', $variante->id);
            if ($varHidUnica) {
                $variante->setRelation('existencias', $varHidUnica->existencias);
            }
        }

        $stockLibre = (int) ($variante->relationLoaded('existencias')
            ? $variante->existencias->sum('cantidad')
            : $variante->existencias()->sum('cantidad'));

        $stockTotal = $stockLibre + max(0, $cantidadReservadaEnCarrito);

        return $stockTotal === 1 && $cantidadReservadaEnCarrito <= 1;
    }

    /**
     * Estructura vacÃ­a normalizada del estado del carrito.
     *
     * @return array<string, mixed>
     */
    private static function estadoCarritoVacio(): array
    {
        return [
            'items' => [],
            'items_piezas_unicas' => [],
            'items_regulares' => [],
            'tiene_piezas_unicas' => false,
            'tiene_productos_regulares' => false,
            'tiene_ambos_tipos' => false,
            'cantidad_piezas_unicas' => 0,
            'cantidad_regulares' => 0,
            'subtotal_piezas_unicas' => 0.0,
            'subtotal_regulares' => 0.0,
            'subtotal' => 0.0,
            'total' => 0.0,
            'cantidad_total' => 0,
            'expira_en_iso' => null,
            'expira_en_ms' => 0,
            'segundos_restantes' => 0,
            'tiempo_formateado' => '05:00 min',
            'vigencia_regulares_dias' => self::DIAS_VIGENCIA_PRODUCTO_COMUN,
        ];
    }

    /**
     * Obtiene el estado actual del carrito separando entre Piezas Ãšnicas (reserva de 5 minutos)
     * y Productos Comunes / Regulares (vigencia de 7 dÃ­as), manteniendo el Total general unificado.
     *
     * @return array<string, mixed>
     */
    public static function obtenerEstadoCarrito(): array
    {
        // [SAFE_ESTADO_CARRITO]
        try {
            // Un visitante sin sesión iniciada jamás puede tener artículos precargados o activos en el carrito (0)
            if (! auth()->check() || ! Schema::hasTable('variantes_sku')) {
                return self::estadoCarritoVacio();
            }

            // Memoizar por petición HTTP para evitar recalcular el carrito dos veces (header + cart-drawer)
            $request = app()->bound('request') ? request() : null;
            $cacheFirma = auth()->id().'|'.json_encode([
                session('carrito_archivum', []),
                session('carrito_precios_congelados', []),
                session('carrito_reservas_ids', []),
                session('carrito_expira_en'),
            ]);

            if (
                $request !== null
                && $request->attributes->get('archivum_estado_carrito_firma') === $cacheFirma
                && is_array($request->attributes->get('archivum_estado_carrito_cache'))
            ) {
                return $request->attributes->get('archivum_estado_carrito_cache');
            }

            /** @var array<int|string, int> $mapaCantidades */
            $mapaCantidades = session('carrito_archivum', []);
            /** @var array<int|string, float> $preciosCongelados */
            $preciosCongelados = (array) session('carrito_precios_congelados', []);

            // Sincronizar con la tabla carrito_items (hidratar si la sesiÃ³n estÃ¡ vacÃ­a o recuperar precios congelados en BD)
            if (auth()->check() && Schema::hasTable('clientes') && Schema::hasTable('carritos') && Schema::hasTable('carrito_items')) {
                $cliente = Cliente::where('usuario_id', auth()->id())->first();
                if ($cliente) {
                    $carritoBd = Carrito::on('mysql')->where('cliente_id', $cliente->id)->first();
                    if ($carritoBd) {
                        $hidratarCantidades = empty($mapaCantidades);
                        foreach ($carritoBd->items as $dbItem) {
                            $varIdBd = (int) $dbItem->variante_sku_id;
                            if ($hidratarCantidades) {
                                $mapaCantidades[$varIdBd] = (int) $dbItem->cantidad;
                            }
                            if ($dbItem->precio_unitario_congelado !== null && ! isset($preciosCongelados[$varIdBd])) {
                                $preciosCongelados[$varIdBd] = (float) $dbItem->precio_unitario_congelado;
                            }
                        }
                        if ($hidratarCantidades && ! empty($mapaCantidades)) {
                            session([
                                'carrito_archivum' => $mapaCantidades,
                                'carrito_precios_congelados' => $preciosCongelados,
                            ]);
                            if (Schema::hasTable('reservas_stock')) {
                                $reservasBdIds = ReservaStock::where('carrito_id', $carritoBd->id)
                                    ->where('estado', 'activa')
                                    ->pluck('id')
                                    ->map(fn ($id) => (int) $id)
                                    ->all();
                                if (! empty($reservasBdIds)) {
                                    session(['carrito_reservas_ids' => $reservasBdIds]);
                                }
                            }
                        } elseif (! empty($preciosCongelados)) {
                            session(['carrito_precios_congelados' => $preciosCongelados]);
                        }
                    }
                }
            }

            if (empty($mapaCantidades)) {
                $vacio = self::estadoCarritoVacio();
                if ($request !== null) {
                    $request->attributes->set('archivum_estado_carrito_firma', $cacheFirma);
                    $request->attributes->set('archivum_estado_carrito_cache', $vacio);
                }

                return $vacio;
            }

            $variantes = VarianteSku::with(['producto.catalogo', 'producto.libro', 'producto.disco', 'producto.coleccionable', 'producto.variantesSku', 'existencias'])
                ->whereIn('id', array_keys($mapaCantidades))
                ->get()
                ->keyBy('id');

            $productosCarrito = $variantes->pluck('producto')->filter()->unique('id')->values();
            if ($productosCarrito->isNotEmpty()) {
                SucursalTenantService::hidratarExistenciasConsolidadas($productosCarrito);
                foreach ($variantes as $varItem) {
                    $varHid = $varItem->producto?->variantesSku?->firstWhere('id', $varItem->id);
                    if ($varHid) {
                        $varItem->setRelation('existencias', $varHid->existencias);
                    }
                }
            }

            /** @var list<int> $idsReservasSesion */
            $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
            $reservasPorVariante = collect();
            if (! empty($idsReservasSesion) && Schema::hasTable('reservas_stock')) {
                $reservasPorVariante = ReservaStock::with('existencia')
                    ->whereIn('id', $idsReservasSesion)
                    ->where('estado', 'activa')
                    ->get()
                    ->groupBy(fn (ReservaStock $r) => (int) ($r->existencia?->variante_sku_id ?? 0));
            }

            $items = [];
            $itemsPiezasUnicas = [];
            $itemsRegulares = [];
            $subtotal = 0.0;
            $subtotalPiezasUnicas = 0.0;
            $subtotalRegulares = 0.0;
            $cantidadTotal = 0;
            $cantidadPiezasUnicas = 0;
            $cantidadRegulares = 0;
            $expiraUnicaCarbon = null;

            foreach ($mapaCantidades as $varianteId => $cantidad) {
                /** @var VarianteSku|null $variante */
                $variante = $variantes->get((int) $varianteId);
                if (! $variante || ! $variante->producto) {
                    continue;
                }

                $producto = $variante->producto;
                $cantidadInt = (int) $cantidad;
                $esPreventa = self::esPiezaPreventa($producto, $variante);
                $esPiezaUnica = self::esVariantePiezaUnica($variante, $cantidadInt);

                // Regla de congelamiento de precio por tipo de producto:
                // - Piezas Ãšnicas: NUNCA llevan precio congelado; siempre reflejan el precio actual ($variante->precio ?? $producto->precio).
                // - Productos Comunes (stock > 1 / catÃ¡logo regular): Respetan su `precio_unitario_congelado` guardado al momento de agregarse.
                $precioCatalogoActual = (float) ($variante->precio ?? $producto->precio);
                if ($esPiezaUnica) {
                    $precioUnitarioCongelado = null;
                    $precio = $precioCatalogoActual;
                    unset($preciosCongelados[(int) $variante->id]);
                } else {
                    if (isset($preciosCongelados[(int) $variante->id]) && (float) $preciosCongelados[(int) $variante->id] > 0) {
                        $precioUnitarioCongelado = (float) $preciosCongelados[(int) $variante->id];
                    } else {
                        $precioUnitarioCongelado = $precioCatalogoActual;
                        $preciosCongelados[(int) $variante->id] = $precioUnitarioCongelado;
                    }
                    $precio = $precioUnitarioCongelado;
                }

                $lineaSubtotal = $precio * $cantidadInt;
                $subtotal += $lineaSubtotal;
                $cantidadTotal += $cantidadInt;

                $subtitulo = $producto->libro?->autor
                    ?? $producto->disco?->artista
                    ?? $producto->coleccionable?->marca
                    ?? 'Acervo Certificado ARCHIVUM';

                $stockLibre = (int) $variante->existencias->sum('cantidad');
                $maxPosible = $cantidadInt + $stockLibre;
                if ($esPreventa && $producto->limite_preventa) {
                    $maxPosible = min($maxPosible, (int) $producto->limite_preventa);
                }
                $maxDisponible = $esPiezaUnica ? 1 : max($cantidadInt, min(20, $maxPosible));

                // Determinar expiraciÃ³n especÃ­fica de esta lÃ­nea
                /** @var Collection<int, ReservaStock> $reservasLinea */
                $reservasLinea = $reservasPorVariante->get((int) $variante->id, collect());
                $expiraLineaCarbon = $reservasLinea
                    ->pluck('expira_en')
                    ->filter(fn ($d) => $d instanceof Carbon)
                    ->sortByDesc(fn (Carbon $d) => $d->getTimestamp())
                    ->first();

                if (! $expiraLineaCarbon instanceof Carbon) {
                    $expiraLineaCarbon = $esPiezaUnica
                        ? (is_string(session('carrito_expira_en')) ? Carbon::parse((string) session('carrito_expira_en')) : now()->addMinutes(self::MINUTOS_EXPIRACION_RESERVA))
                        : now()->addDays(self::DIAS_VIGENCIA_PRODUCTO_COMUN);
                }

                if ($esPiezaUnica) {
                    if ($expiraUnicaCarbon === null || $expiraLineaCarbon->gt($expiraUnicaCarbon)) {
                        $expiraUnicaCarbon = $expiraLineaCarbon;
                    }
                }

                $itemData = [
                    'variante_sku_id' => (int) $variante->id,
                    'sku' => $variante->sku,
                    'nombre' => $producto->nombre,
                    'subtitulo' => $subtitulo,
                    'graduacion' => $variante->descripcion ?? 'MINT (M)',
                    'tipo' => $producto->catalogo?->tipo ?? 'coleccionable',
                    'es_preventa' => $esPreventa,
                    'limite_preventa' => $producto->limite_preventa,
                    'precio' => $precio,
                    'precio_unitario_congelado' => $precioUnitarioCongelado,
                    'precio_catalogo_actual' => $precioCatalogoActual,
                    'tiene_precio_congelado' => ! $esPiezaUnica,
                    'cambio_precio_catalogo' => ! $esPiezaUnica && abs($precioCatalogoActual - $precio) >= 0.01,
                    'cantidad' => $cantidadInt,
                    'subtotal' => $lineaSubtotal,
                    'stock_libre' => $stockLibre,
                    'disponibles_adicionales' => $stockLibre,
                    'es_pieza_unica' => $esPiezaUnica,
                    'vigencia_tipo' => $esPiezaUnica ? '5_minutos' : '7_dias',
                    'vigencia_etiqueta' => $esPiezaUnica ? 'Reserva de 5 min' : 'Guardado por 7 dÃ­as',
                    'expira_en_iso' => $expiraLineaCarbon->toIso8601String(),
                    'max_disponible' => $maxDisponible,
                    'imagen' => $producto->imagen,
                ];

                $items[] = $itemData;

                if ($esPiezaUnica) {
                    $itemsPiezasUnicas[] = $itemData;
                    $subtotalPiezasUnicas += $lineaSubtotal;
                    $cantidadPiezasUnicas += $cantidadInt;
                } else {
                    $itemsRegulares[] = $itemData;
                    $subtotalRegulares += $lineaSubtotal;
                    $cantidadRegulares += $cantidadInt;
                }
            }

            $tienePiezasUnicas = ! empty($itemsPiezasUnicas);
            $tieneProductosRegulares = ! empty($itemsRegulares);

            if ($tienePiezasUnicas) {
                if (! $expiraUnicaCarbon instanceof Carbon) {
                    $expiraEnIso = session('carrito_expira_en');
                    $expiraUnicaCarbon = is_string($expiraEnIso)
                        ? Carbon::parse($expiraEnIso)
                        : now()->addMinutes(self::MINUTOS_EXPIRACION_RESERVA);
                }

                $segundosRestantes = max(0, (int) now()->diffInSeconds($expiraUnicaCarbon, false));
                $minutos = intdiv($segundosRestantes, 60);
                $segundos = $segundosRestantes % 60;
                $tiempoFormateado = sprintf('%02d:%02d min', $minutos, $segundos);
                $expiraIsoFinal = $expiraUnicaCarbon->toIso8601String();
                $expiraMsFinal = $expiraUnicaCarbon->getTimestamp() * 1000;
            } else {
                // Solo hay productos comunes: no aplica temporizador de 5 minutos
                $segundosRestantes = 0;
                $tiempoFormateado = '05:00 min';
                $expiraIsoFinal = null;
                $expiraMsFinal = 0;
            }

            $resultado = [
                'items' => $items,
                'items_piezas_unicas' => $itemsPiezasUnicas,
                'items_regulares' => $itemsRegulares,
                'tiene_piezas_unicas' => $tienePiezasUnicas,
                'tiene_productos_regulares' => $tieneProductosRegulares,
                'tiene_ambos_tipos' => $tienePiezasUnicas && $tieneProductosRegulares,
                'cantidad_piezas_unicas' => $cantidadPiezasUnicas,
                'cantidad_regulares' => $cantidadRegulares,
                'subtotal_piezas_unicas' => $subtotalPiezasUnicas,
                'subtotal_regulares' => $subtotalRegulares,
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'cantidad_total' => $cantidadTotal,
                'expira_en_iso' => $expiraIsoFinal,
                'expira_en_ms' => $expiraMsFinal,
                'segundos_restantes' => $segundosRestantes,
                'tiempo_formateado' => $tiempoFormateado,
                'vigencia_regulares_dias' => self::DIAS_VIGENCIA_PRODUCTO_COMUN,
            ];

            if ($request !== null) {
                $request->attributes->set('archivum_estado_carrito_firma', $cacheFirma);
                $request->attributes->set('archivum_estado_carrito_cache', $resultado);
            }

            return $resultado;
        } catch (\Throwable $e) {
            return self::estadoCarritoVacio();
        }
    }

    /**
     * Determina si un producto o variante estÃ¡ catalogado bajo rÃ©gimen de Preventa.
     */
    public static function esPiezaPreventa(Producto $producto, ?VarianteSku $variante = null): bool
    {
        if ((bool) ($producto->es_preventa ?? false)) {
            return true;
        }

        if (($producto->limite_preventa ?? null) !== null && (int) $producto->limite_preventa > 0) {
            return true;
        }

        if (stripos($producto->nombre, 'PREVENTA') !== false || stripos((string) $producto->descripcion, 'PREVENTA') !== false) {
            return true;
        }

        if ($variante && stripos((string) $variante->descripcion, 'PREVENTA') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Obtiene la promociÃ³n activa o preventa programada asociada a un producto (si existe).
     */
    public static function obtenerPromocionDeProducto(?Producto $producto): ?Promocion
    {
        if ($producto === null || ! Schema::hasTable('promociones') || ! Schema::hasColumn('promociones', 'producto_id')) {
            return null;
        }

        $promociones = $producto->relationLoaded('promociones')
            ? $producto->promociones
            : Promocion::where('producto_id', $producto->id)->where('activa', true)->get();

        /** @var Promocion|null $promo */
        $promo = $promociones->first(fn (Promocion $p): bool => in_array($p->faseActual(), ['preventa_exclusiva', 'abierta_publico', 'programada'], true));

        return $promo;
    }

    /**
     * Limpia las cachés por petición de piezas únicas y reservas activas
     * (se invoca tras crear, modificar o liberar reservas).
     */
    public static function limpiarCacheDisponibilidadRequest(): void
    {
        if (app()->bound('request')) {
            $req = request();
            $req->attributes->remove('archivum_mapa_piezas_unicas');
            $req->attributes->remove('archivum_mapa_reservas_activas');
            $req->attributes->remove('archivum_estado_carrito_firma');
            $req->attributes->remove('archivum_estado_carrito_cache');
        }
    }

    /**
     * Obtiene el mapa de reservas activas NO expiradas agrupadas por `variante_sku_id`
     * a través de todas las sucursales activas (memoizado por petición HTTP).
     *
     * @return array<int, array{cantidad: int, carrito_ids: list<int>}>
     */
    public static function obtenerMapaReservasActivasPorVariante(): array
    {
        $request = app()->bound('request') ? request() : null;
        if ($request !== null && is_array($request->attributes->get('archivum_mapa_reservas_activas'))) {
            /** @var array<int, array{cantidad: int, carrito_ids: list<int>}> $cached */
            $cached = $request->attributes->get('archivum_mapa_reservas_activas');

            return $cached;
        }

        $mapa = [];
        $ahora = now();

        $acumularDesdeConexion = static function (string $connName) use (&$mapa, $ahora): void {
            try {
                if (
                    ! Schema::connection($connName)->hasTable('reservas_stock')
                    || ! Schema::connection($connName)->hasTable('existencias')
                ) {
                    return;
                }

                $rows = DB::connection($connName)
                    ->table('reservas_stock')
                    ->join('existencias', 'existencias.id', '=', 'reservas_stock.existencia_id')
                    ->where('reservas_stock.estado', 'activa')
                    ->where(function ($q) use ($ahora): void {
                        $q->whereNull('reservas_stock.expira_en')
                            ->orWhere('reservas_stock.expira_en', '>', $ahora);
                    })
                    ->select([
                        'existencias.variante_sku_id',
                        'reservas_stock.cantidad',
                        'reservas_stock.carrito_id',
                    ])
                    ->get();

                foreach ($rows as $row) {
                    $vId = (int) ($row->variante_sku_id ?? 0);
                    if ($vId <= 0) {
                        continue;
                    }

                    if (! isset($mapa[$vId])) {
                        $mapa[$vId] = [
                            'cantidad' => 0,
                            'carrito_ids' => [],
                        ];
                    }

                    $mapa[$vId]['cantidad'] += (int) ($row->cantidad ?? 0);
                    if (! empty($row->carrito_id)) {
                        $mapa[$vId]['carrito_ids'][] = (int) $row->carrito_id;
                    }
                }
            } catch (\Throwable) {
                // Continuar con el resto de conexiones si una sede no responde
            }
        };

        if (app()->environment('testing')) {
            $acumularDesdeConexion((string) config('database.default', 'sqlite'));
        } else {
            $sucursales = SucursalTenantService::obtenerSucursalesActivasConBd();
            $conexionesConsultadas = [];

            if ($sucursales->isEmpty()) {
                $acumularDesdeConexion('sucursal');
            } else {
                foreach ($sucursales as $suc) {
                    $connName = SucursalTenantService::obtenerNombreConexion($suc);
                    if (isset($conexionesConsultadas[$connName])) {
                        continue;
                    }
                    $conexionesConsultadas[$connName] = true;
                    $acumularDesdeConexion($connName);
                }
            }
        }

        foreach ($mapa as $vId => $info) {
            $mapa[$vId]['carrito_ids'] = array_values(array_unique($info['carrito_ids']));
        }

        if ($request !== null) {
            $request->attributes->set('archivum_mapa_reservas_activas', $mapa);
        }

        return $mapa;
    }

    /**
     * Obtiene el resumen de reservas activas vigentes para una variante SKU específica.
     *
     * @return array{cantidad: int, carrito_ids: list<int>}
     */
    public static function obtenerReservasActivasDeVariante(int $varianteSkuId): array
    {
        $mapa = self::obtenerMapaReservasActivasPorVariante();

        return $mapa[$varianteSkuId] ?? [
            'cantidad' => 0,
            'carrito_ids' => [],
        ];
    }

    /**
     * Calcula la disponibilidad efectiva de una variante SKU descontando reservas activas
     * no expiradas y el estado de `piezas_unicas` (priorizando `reservada` sobre `disponible`).
     *
     * @return array{
     *     stock_disponible: int,
     *     reservas_activas_cantidad: int,
     *     pieza_unica: ?PiezaUnica,
     *     es_pieza_unica: bool,
     *     esta_reservada: bool,
     *     esta_agotado: bool
     * }
     */
    public static function obtenerResumenDisponibilidadVariante(?VarianteSku $variante, bool $esEdicionLimitada = false): array
    {
        if ($variante === null) {
            return [
                'stock_disponible' => 0,
                'reservas_activas_cantidad' => 0,
                'pieza_unica' => null,
                'es_pieza_unica' => $esEdicionLimitada,
                'esta_reservada' => false,
                'esta_agotado' => true,
            ];
        }

        $varianteId = (int) $variante->id;
        $stockExistencias = max(0, (int) $variante->existencias->sum('cantidad'));
        $piezaUnica = self::obtenerPiezaUnicaDeVariante($varianteId);
        $reservasInfo = self::obtenerReservasActivasDeVariante($varianteId);
        $cantidadReservada = (int) ($reservasInfo['cantidad'] ?? 0);
        $esPiezaUnica = $piezaUnica !== null || $esEdicionLimitada;

        if ($piezaUnica !== null) {
            $estaReservada = $piezaUnica->estado === 'reservada' || $cantidadReservada > 0;
            $estaVendida = $piezaUnica->estado === 'vendida';

            if ($estaReservada) {
                return [
                    'stock_disponible' => 0,
                    'reservas_activas_cantidad' => max(1, $cantidadReservada),
                    'pieza_unica' => $piezaUnica,
                    'es_pieza_unica' => true,
                    'esta_reservada' => true,
                    'esta_agotado' => true,
                ];
            }

            if ($estaVendida || $stockExistencias <= 0) {
                return [
                    'stock_disponible' => 0,
                    'reservas_activas_cantidad' => $cantidadReservada,
                    'pieza_unica' => $piezaUnica,
                    'es_pieza_unica' => true,
                    'esta_reservada' => false,
                    'esta_agotado' => true,
                ];
            }

            return [
                'stock_disponible' => 1,
                'reservas_activas_cantidad' => 0,
                'pieza_unica' => $piezaUnica,
                'es_pieza_unica' => true,
                'esta_reservada' => false,
                'esta_agotado' => false,
            ];
        }

        // Producto regular o edición limitada sin registro en piezas_unicas:
        // `existencias.cantidad` ya se descuenta al crear cada reserva; si llega a 0 habiendo
        // reservas activas vigentes, se marca como reservada temporalmente.
        $stockDisponible = $stockExistencias;
        $estaReservada = $stockDisponible <= 0 && $cantidadReservada > 0;
        $estaAgotado = $stockDisponible <= 0;

        return [
            'stock_disponible' => $stockDisponible,
            'reservas_activas_cantidad' => $cantidadReservada,
            'pieza_unica' => null,
            'es_pieza_unica' => $esPiezaUnica,
            'esta_reservada' => $estaReservada,
            'esta_agotado' => $estaAgotado,
        ];
    }

    /**
     * Obtiene el registro de PiezaUnica asociado a una variante SKU (si se trata de un ejemplar único 1/1),
     * priorizando siempre `reservada` > `vendida` > `disponible` entre sedes.
     */
    public static function obtenerPiezaUnicaDeVariante(int $varianteSkuId): ?PiezaUnica
    {
        $prioridadEstado = static fn (?string $estado): int => match ($estado) {
            'reservada' => 3,
            'vendida' => 2,
            default => 1,
        };

        if (app()->environment('testing')) {
            if (! Schema::hasTable('piezas_unicas') || ! Schema::hasTable('existencias')) {
                return null;
            }

            $piezas = PiezaUnica::with('existencia.sucursal')
                ->whereHas('existencia', fn ($q) => $q->where('variante_sku_id', $varianteSkuId))
                ->get();

            return $piezas
                ->sortByDesc(fn (PiezaUnica $p): int => $prioridadEstado($p->estado))
                ->first();
        }

        $request = app()->bound('request') ? request() : null;
        $mapaPiezas = $request !== null ? $request->attributes->get('archivum_mapa_piezas_unicas') : null;

        if (! is_array($mapaPiezas)) {
            $mapaPiezas = [];
            $sucursales = SucursalTenantService::obtenerSucursalesActivasConBd();
            $conexionesConsultadas = [];

            foreach ($sucursales as $suc) {
                try {
                    $connName = SucursalTenantService::obtenerNombreConexion($suc);
                    if (isset($conexionesConsultadas[$connName])) {
                        continue;
                    }
                    $conexionesConsultadas[$connName] = true;

                    $piezas = PiezaUnica::on($connName)
                        ->with('existencia')
                        ->get();
                    foreach ($piezas as $p) {
                        $p->existencia?->setRelation('sucursal', $suc);
                        $vId = (int) ($p->existencia?->variante_sku_id ?? 0);
                        if ($vId <= 0) {
                            continue;
                        }

                        if (
                            ! isset($mapaPiezas[$vId])
                            || $prioridadEstado($p->estado) > $prioridadEstado($mapaPiezas[$vId]->estado)
                        ) {
                            $mapaPiezas[$vId] = $p;
                        }
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            if ($request !== null) {
                $request->attributes->set('archivum_mapa_piezas_unicas', $mapaPiezas);
            }
        }

        return $mapaPiezas[$varianteSkuId] ?? null;
    }

    /**
     * Agrega una pieza al carrito de adquisiciones:
     * 1. Libera reservas expiradas previamente.
     * 2. Valida cupo estricto de preventa (si aplica) y stock disponible en bÃ³veda.
     * 3. Descuenta inmediatamente el stock en `existencias` de forma temporal y crea
     *    el registro en `reservas_stock` con temporizador de 5 minutos.
     */
    public function agregar(Request $request): RedirectResponse|JsonResponse
    {
        if (! auth()->check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'unauthenticated',
                    'message' => 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.',
                    'login_url' => route('login'),
                    'redirect' => route('login'),
                ], 401);
            }

            session(['url.intended' => url()->previous() ?: route('public.home')]);

            return redirect()->route('login')
                ->with('status', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.')
                ->with('auth_notice', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.');
        }

        self::liberarReservasExpiradas();

        $validated = $request->validate([
            'variante_sku_id' => ['required', 'integer', 'exists:variantes_sku,id'],
            'cantidad' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $varianteId = (int) $validated['variante_sku_id'];
        $cantidad = (int) ($validated['cantidad'] ?? 1);

        $variante = VarianteSku::with(['producto.variantesSku', 'existencias'])->findOrFail($varianteId);
        $producto = $variante->producto;
        $nombrePieza = $producto?->nombre ?? 'Pieza seleccionada';

        /** @var array<int, int> $carrito */
        $carrito = session('carrito_archivum', []);
        $cantidadActualEnCarrito = (int) ($carrito[$varianteId] ?? 0);

        // 0. Validar que la pieza no estÃ© dada de baja del catÃ¡logo
        if ($producto && ! $producto->activo) {
            $mensajeInactivo = "La pieza Â«{$nombrePieza}Â» ha sido dada de baja del catÃ¡logo y no se encuentra disponible para reserva.";

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $mensajeInactivo,
                ], 422);
            }

            return back()
                ->with('error', $mensajeInactivo)
                ->withErrors(['stock' => $mensajeInactivo]);
        }

        // 0.B Validar Fase de Preventa Exclusiva para Clientes Frecuentes (5+ compras) vs Apertura al PÃºblico General
        if ($producto) {
            $promoProducto = self::obtenerPromocionDeProducto($producto);
            $usuarioActual = $request->user();
            $clienteActual = $usuarioActual && Schema::hasTable('clientes')
                ? Cliente::with(['pedidos', 'clienteFrecuente'])->where('usuario_id', $usuarioActual->id)->first()
                : null;

            if ($promoProducto !== null) {
                $fasePromo = $promoProducto->faseActual();

                if ($fasePromo === 'programada') {
                    $fechaInicioStr = $promoProducto->fechaInicioPreventa()->format('d/m/Y H:i');
                    $mensajeProgramada = "Lanzamiento Programado: La preventa de Â«{$nombrePieza}Â» aÃºn no ha iniciado (inicia el {$fechaInicioStr}).";

                    if ($request->expectsJson()) {
                        return response()->json([
                            'status' => 'error',
                            'message' => $mensajeProgramada,
                        ], 422);
                    }

                    return back()
                        ->with('error', $mensajeProgramada)
                        ->withErrors(['stock' => $mensajeProgramada]);
                }

                if ($fasePromo === 'preventa_exclusiva' && ! $promoProducto->puedeAdquirir($usuarioActual, $clienteActual)) {
                    $comprasActuales = $clienteActual?->totalComprasRealizadas() ?? 0;
                    $fechaAperturaStr = $promoProducto->fechaAperturaPublica()->format('d/m/Y H:i');
                    $mensajePreventaExclusiva = "Fase de Preventa Exclusiva VIP: Â«{$nombrePieza}Â» se encuentra en acceso anticipado exclusivo para Clientes Frecuentes (mÃ­nimo 5 compras completadas; compras actuales: {$comprasActuales}). La promociÃ³n se desbloquearÃ¡ para el pÃºblico general el {$fechaAperturaStr}.";

                    if ($request->expectsJson()) {
                        return response()->json([
                            'status' => 'error',
                            'message' => $mensajePreventaExclusiva,
                        ], 422);
                    }

                    return back()
                        ->with('error', $mensajePreventaExclusiva)
                        ->withErrors(['stock' => $mensajePreventaExclusiva]);
                }
            } elseif ($producto->preventa_exclusiva_hasta instanceof Carbon && now()->lt($producto->preventa_exclusiva_hasta)) {
                $esAutorizado = ($usuarioActual && method_exists($usuarioActual, 'esAdmin') && $usuarioActual->esAdmin())
                    || ($clienteActual !== null && $clienteActual->esClienteFrecuente());

                if (! $esAutorizado) {
                    $comprasActuales = $clienteActual?->totalComprasRealizadas() ?? 0;
                    $fechaAperturaStr = $producto->preventa_exclusiva_hasta->format('d/m/Y H:i');
                    $mensajePreventaExclusiva = "Fase de Preventa Exclusiva VIP: Â«{$nombrePieza}Â» se encuentra en acceso anticipado exclusivo para Clientes Frecuentes (mÃ­nimo 5 compras completadas; compras actuales: {$comprasActuales}). Se abrirÃ¡ al pÃºblico general el {$fechaAperturaStr}.";

                    if ($request->expectsJson()) {
                        return response()->json([
                            'status' => 'error',
                            'message' => $mensajePreventaExclusiva,
                        ], 422);
                    }

                    return back()
                        ->with('error', $mensajePreventaExclusiva)
                        ->withErrors(['stock' => $mensajePreventaExclusiva]);
                }
            }
        }

        // 1. Control estricto en Preventas: bloquear sobreventa si se supera el lote autorizado por Compras
        if ($producto && self::esPiezaPreventa($producto, $variante)) {
            try {
                app(PreventaService::class)->validarCupoPreventa($producto->id, $cantidadActualEnCarrito + $cantidad);
            } catch (RuntimeException $e) {
                $mensajePreventa = $e->getMessage();

                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $mensajePreventa,
                    ], 422);
                }

                return back()
                    ->with('error', $mensajePreventa)
                    ->withErrors(['stock' => $mensajePreventa]);
            }
        }

        // 2. Validar exclusividad de Pieza Única (1/1) y bloqueo de concurrencia (5 min)
        self::limpiarCacheDisponibilidadRequest();

        if ($producto) {
            SucursalTenantService::hidratarExistenciasConsolidadas([$producto]);
            $varianteHidratada = $producto->variantesSku->firstWhere('id', $varianteId);
            if ($varianteHidratada) {
                $variante->setRelation('existencias', $varianteHidratada->existencias);
            }
        }

        $resumenDisp = self::obtenerResumenDisponibilidadVariante(
            $variante,
            (bool) ($producto?->coleccionable?->edicion_limitada ?? false)
        );
        $piezaUnica = $resumenDisp['pieza_unica'];
        $reservasActivasCant = (int) $resumenDisp['reservas_activas_cantidad'];
        $stockLibreEnBoveda = (int) $resumenDisp['stock_disponible'];

        if ($stockLibreEnBoveda <= 0 && ! $resumenDisp['esta_reservada'] && $piezaUnica === null && $reservasActivasCant <= 0) {
            $stockLibreEnBoveda = (int) DB::connection('mysql')
                ->table('existencias')
                ->where('variante_sku_id', $varianteId)
                ->sum('cantidad');
        }

        if ($piezaUnica !== null) {
            if ($piezaUnica->estado === 'reservada' || $reservasActivasCant > 0) {
                $mensajeBloqueo = "Bloqueo de concurrencia: La pieza única «{$nombrePieza}» (Serie: {$piezaUnica->numero_serie}) se encuentra reservada temporalmente en bóveda por otro cliente (bloqueo activo de 5 minutos) y no está disponible en bóveda.";

                return $request->expectsJson()
                    ? response()->json(['status' => 'error', 'message' => $mensajeBloqueo], 422)
                    : back()->with('error', $mensajeBloqueo)->withErrors(['stock' => $mensajeBloqueo]);
            }

            if ($piezaUnica->estado === 'vendida' || $stockLibreEnBoveda <= 0) {
                $mensajeVendida = "Operación bloqueada: La pieza única «{$nombrePieza}» (Serie: {$piezaUnica->numero_serie}) se encuentra AGOTADO y no se encuentra disponible en bóveda.";

                return $request->expectsJson()
                    ? response()->json(['status' => 'error', 'message' => $mensajeVendida], 422)
                    : back()->with('error', $mensajeVendida)->withErrors(['stock' => $mensajeVendida]);
            }

            if (($cantidadActualEnCarrito + $cantidad) > 1 && $stockLibreEnBoveda <= 1) {
                $mensajeUnica = "Exclusividad de Pieza Única: El ejemplar «{$nombrePieza}» (Serie: {$piezaUnica->numero_serie}) es una edición única (1/1) y no permite adquirir múltiples unidades.";

                return $request->expectsJson()
                    ? response()->json(['status' => 'error', 'message' => $mensajeUnica], 422)
                    : back()->with('error', $mensajeUnica)->withErrors(['stock' => $mensajeUnica]);
            }
        }

        if ($stockLibreEnBoveda <= 0) {
            if ($reservasActivasCant > 0) {
                $mensajeReservado = "Bloqueo de concurrencia: «{$nombrePieza}» se encuentra reservado temporalmente en el carrito de otro cliente y no está disponible en este momento.";

                return $request->expectsJson()
                    ? response()->json(['status' => 'error', 'message' => $mensajeReservado], 422)
                    : back()->with('error', $mensajeReservado)->withErrors(['stock' => $mensajeReservado]);
            }

            $mensajeAgotado = $producto && self::esPiezaPreventa($producto, $variante)
                ? "Sobreventa bloqueada: El lote autorizado de preventa para «{$nombrePieza}» se encuentra AGOTADO y no se encuentra disponible en bóveda."
                : "Operación bloqueada: El artículo «{$nombrePieza}» se encuentra AGOTADO y no se encuentra disponible en bóveda.";

            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $mensajeAgotado], 422)
                : back()->with('error', $mensajeAgotado)->withErrors(['stock' => $mensajeAgotado]);
        }

        if ($cantidad > $stockLibreEnBoveda) {
            $mensajeInsuficiente = $producto && self::esPiezaPreventa($producto, $variante)
                ? "Sobreventa bloqueada: La cantidad solicitada supera las unidades previstas por compras disponibles en bÃ³veda ({$stockLibreEnBoveda}) para Â«{$nombrePieza}Â»."
                : "OperaciÃ³n bloqueada: No hay suficientes ejemplares de Â«{$nombrePieza}Â» disponibles en bÃ³veda (stock actual: {$stockLibreEnBoveda}).";

            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $mensajeInsuficiente], 422)
                : back()->with('error', $mensajeInsuficiente)->withErrors(['stock' => $mensajeInsuficiente]);
        }

        $esPiezaUnicaVariante = self::esVariantePiezaUnica($variante, $cantidadActualEnCarrito);
        $expiraEn = $esPiezaUnicaVariante
            ? now()->addMinutes(self::MINUTOS_EXPIRACION_RESERVA)
            : now()->addDays(self::DIAS_VIGENCIA_PRODUCTO_COMUN);

        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
        $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
        $clienteIdRem = $carritoBd?->cliente_id;
        $clienteIdGlobal = $carritoBd?->cliente_id;
        $porDescontar = $cantidad;

        // Buscar la sucursal con stock disponible usando las existencias consolidadas de las sedes
        $sucursalIdPreferida = $variante->existencias
            ->where('cantidad', '>', 0)
            ->sortByDesc('cantidad')
            ->first()?->sucursal_id
            ?? DB::connection('mysql')
                ->table('existencias')
                ->where('variante_sku_id', $varianteId)
                ->where('cantidad', '>', 0)
                ->orderByDesc('cantidad')
                ->value('sucursal_id');

        $sucursalesOrdenadas = app()->environment('testing')
            ? collect([null])
            : SucursalTenantService::obtenerSucursalesActivasConBd()
                ->sortByDesc(fn ($s) => (int) ($s->id === $sucursalIdPreferida))
                ->values();

        if ($sucursalesOrdenadas->isEmpty()) {
            $sucursalesOrdenadas = collect([null]);
        }

        foreach ($sucursalesOrdenadas as $sucCand) {
            if ($porDescontar <= 0) {
                break;
            }
            try {
                if ($sucCand !== null) {
                    SucursalTenantService::conectar($sucCand);
                }
                $connReserva = $sucCand !== null
                    ? SucursalTenantService::obtenerNombreConexion($sucCand)
                    : (app()->environment('testing') ? (string) config('database.default', 'sqlite') : 'sucursal');

                $cantCand = (int) DB::connection($connReserva)
                    ->table('existencias')
                    ->where('variante_sku_id', $varianteId)
                    ->sum('cantidad');

                if ($cantCand <= 0) {
                    continue;
                }

                DB::connection($connReserva)->transaction(function () use (
                    $connReserva,
                    $varianteId,
                    $expiraEn,
                    $esPiezaUnicaVariante,
                    $clienteIdGlobal,
                    &$porDescontar,
                    &$idsReservasSesion
                ): void {
                    $existencias = Existencia::on($connReserva)
                        ->where('variante_sku_id', $varianteId)
                        ->where('cantidad', '>', 0)
                        ->orderByDesc('cantidad')
                        ->lockForUpdate()
                        ->get();

                    // Resolver o crear el carrito local de esta sucursal sin violar carritos_cliente_id_unique ni clientes_usuario_id_foreign
                    $carritoIdLocal = null;
                    if (! empty($clienteIdGlobal)) {
                        if ($connReserva !== 'mysql' && ! app()->environment('testing')) {
                            $clienteRaw = DB::connection('mysql')
                                ->table('clientes')
                                ->where('id', $clienteIdGlobal)
                                ->first();

                            if ($clienteRaw) {
                                if (! empty($clienteRaw->usuario_id)) {
                                    $usuarioRaw = DB::connection('mysql')
                                        ->table('usuarios')
                                        ->where('id', $clienteRaw->usuario_id)
                                        ->first();
                                    if ($usuarioRaw) {
                                        DB::connection($connReserva)
                                            ->table('usuarios')
                                            ->updateOrInsert(['id' => $usuarioRaw->id], (array) $usuarioRaw);
                                    }
                                }

                                DB::connection($connReserva)
                                    ->table('clientes')
                                    ->updateOrInsert(['id' => $clienteRaw->id], (array) $clienteRaw);
                            }
                        }

                        $carritoIdLocal = DB::connection($connReserva)
                            ->table('carritos')
                            ->where('cliente_id', $clienteIdGlobal)
                            ->value('id');

                        if (! $carritoIdLocal) {
                            $carritoIdLocal = DB::connection($connReserva)
                                ->table('carritos')
                                ->insertGetId([
                                    'cliente_id' => $clienteIdGlobal,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                        }
                    }

                    foreach ($existencias as $existencia) {
                        if ($porDescontar <= 0) {
                            break;
                        }

                        $descuentoSucursal = min((int) $existencia->cantidad, $porDescontar);
                        $existencia->decrement('cantidad', $descuentoSucursal);

                        if ($connReserva !== 'mysql' && ! app()->environment('testing')) {
                            DB::connection('mysql')
                                ->table('existencias')
                                ->where('variante_sku_id', $varianteId)
                                ->where('cantidad', '>=', $descuentoSucursal)
                                ->limit(1)
                                ->decrement('cantidad', $descuentoSucursal);
                        }

                        $porDescontar -= $descuentoSucursal;

                        $piezaUnicaLocal = PiezaUnica::on($connReserva)
                            ->where('existencia_id', $existencia->id)
                            ->where('estado', 'disponible')
                            ->lockForUpdate()
                            ->first();

                        if ($piezaUnicaLocal) {
                            $piezaUnicaLocal->update(['estado' => 'reservada']);
                        }

                        $reserva = ReservaStock::on($connReserva)->create([
                            'existencia_id' => $existencia->id,
                            'pedido_id' => null,
                            'carrito_id' => $carritoIdLocal,
                            'cantidad' => $descuentoSucursal,
                            'expira_en' => $expiraEn,
                            'estado' => 'activa',
                        ]);

                        $idsReservasSesion[] = (int) $reserva->id;
                    }

                    if ($esPiezaUnicaVariante && ! empty($idsReservasSesion)) {
                        ReservaStock::on($connReserva)
                            ->whereIn('id', $idsReservasSesion)
                            ->where('estado', 'activa')
                            ->where('expira_en', '<=', now()->addMinutes(15))
                            ->update(['expira_en' => $expiraEn]);
                    }
                });
            } catch (\Throwable $e) {
                Log::warning('[CarritoAgregar] Sede omitida: '.$e->getMessage());
            }
        }

        self::limpiarCacheDisponibilidadRequest();

        if ($porDescontar > 0) {
            throw new RuntimeException('El artÃ­culo acaba de agotarse en bÃ³veda.');
        }

        $carrito[$varianteId] = $cantidadActualEnCarrito + $cantidad;

        // Congelar el precio unitario vigente EXCLUSIVAMENTE para Productos Comunes (no aplica a Piezas Ãšnicas).
        // Si el cliente ya tenÃ­a este producto comÃºn en el carrito y agrega mÃ¡s unidades, se conserva el precio congelado original.
        /** @var array<int, float> $preciosCongelados */
        $preciosCongelados = (array) session('carrito_precios_congelados', []);
        if ($esPiezaUnicaVariante) {
            unset($preciosCongelados[$varianteId]);
        } elseif (! isset($preciosCongelados[$varianteId]) || (float) $preciosCongelados[$varianteId] <= 0) {
            $preciosCongelados[$varianteId] = (float) ($variante->precio ?? $producto?->precio ?? 0.0);
        }

        $datosSesion = [
            'carrito_archivum' => $carrito,
            'carrito_precios_congelados' => $preciosCongelados,
            'carrito_reservas_ids' => array_values(array_unique($idsReservasSesion)),
        ];

        if ($esPiezaUnicaVariante) {
            $datosSesion['carrito_expira_en'] = $expiraEn->toIso8601String();
        }

        session($datosSesion);

        $this->sincronizarCarritoBaseDatos($carrito);
        Cache::forget('archivum_existencias_arr_v2');

        $mensajeExito = $esPiezaUnicaVariante
            ? "Â«{$nombrePieza}Â» reservada temporalmente por 5 minutos en tu Carrito de Compras."
            : "Â«{$nombrePieza}Â» agregada a tu Carrito de Compras (guardada por 7 dÃ­as).";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $mensajeExito,
                'carrito' => self::obtenerEstadoCarrito(),
            ]);
        }

        return back()
            ->with('status', $mensajeExito)
            ->with('abrir_carrito', true);
    }

    /**
     * Actualiza la cantidad de unidades seleccionadas de un artÃ­culo en el carrito,
     * recalculando y ajustando de forma transaccional el stock en `existencias` y en `reservas_stock`.
     */
    public function actualizarCantidad(Request $request, int $varianteSkuId): JsonResponse|RedirectResponse
    {
        if (! auth()->check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'unauthenticated',
                    'message' => 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.',
                    'login_url' => route('login'),
                    'redirect' => route('login'),
                ], 401);
            }

            session(['url.intended' => url()->previous() ?: route('public.home')]);

            return redirect()->route('login')
                ->with('status', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.')
                ->with('auth_notice', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.');
        }

        self::liberarReservasExpiradas();

        $validated = $request->validate([
            'cantidad' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $nuevaCantidad = (int) $validated['cantidad'];

        /** @var array<int, int> $carrito */
        $carrito = session('carrito_archivum', []);

        if (! isset($carrito[$varianteSkuId])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'El artÃ­culo no se encuentra en tu Carrito de Compras.',
                ], 404);
            }

            return back()->with('error', 'El artÃ­culo no se encuentra en el carrito.');
        }

        $cantidadActual = (int) $carrito[$varianteSkuId];

        if ($nuevaCantidad === $cantidadActual) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Cantidad sin cambios.',
                    'carrito' => self::obtenerEstadoCarrito(),
                ]);
            }

            return back();
        }

        $variante = VarianteSku::with(['producto.variantesSku', 'existencias'])->findOrFail($varianteSkuId);
        $producto = $variante->producto;
        $nombrePieza = $producto?->nombre ?? 'Pieza seleccionada';

        // Validar exclusividad de Pieza Ãšnica (1/1)
        $piezaUnica = self::obtenerPiezaUnicaDeVariante($varianteSkuId);
        if ($piezaUnica !== null && $nuevaCantidad > 1) {
            $mensajeUnica = "Exclusividad de Pieza Ãšnica: El ejemplar Â«{$nombrePieza}Â» (Serie: {$piezaUnica->numero_serie}) es una ediciÃ³n Ãºnica (1/1) y no permite seleccionar mÃºltiples unidades.";
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $mensajeUnica,
                ], 422);
            }

            return back()->with('error', $mensajeUnica);
        }

        $diferencia = $nuevaCantidad - $cantidadActual;
        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
        $esPiezaUnicaVariante = self::esVariantePiezaUnica($variante, $cantidadActual);
        $expiraEn = $esPiezaUnicaVariante
            ? (is_string(session('carrito_expira_en'))
                ? Carbon::parse((string) session('carrito_expira_en'))
                : now()->addMinutes(self::MINUTOS_EXPIRACION_RESERVA))
            : now()->addDays(self::DIAS_VIGENCIA_PRODUCTO_COMUN);

        if ($diferencia > 0) {
            // Validar cupo de preventa si aplica
            if ($producto && self::esPiezaPreventa($producto, $variante)) {
                try {
                    app(PreventaService::class)->validarCupoPreventa($producto->id, $nuevaCantidad);
                } catch (RuntimeException $e) {
                    if ($request->expectsJson()) {
                        return response()->json([
                            'status' => 'error',
                            'message' => $e->getMessage(),
                        ], 422);
                    }

                    return back()->with('error', $e->getMessage());
                }
            }

            $stockLibreEnBoveda = 0;
            $dbOrigCheck = config('database.connections.sucursal.database');
            foreach (Sucursal::on('mysql')->whereNotNull('db_database')->get() as $sucCheck) {
                SucursalTenantService::conectar($sucCheck);
                if (true) {
                    $stockLibreEnBoveda += (int) DB::connection('sucursal')
                        ->table('existencias')
                        ->where('variante_sku_id', $varianteId)
                        ->sum('cantidad');
                }
            }
            if ($stockLibreEnBoveda <= 0) {
                $stockLibreEnBoveda = (int) DB::connection('mysql')
                    ->table('existencias')
                    ->where('variante_sku_id', $varianteId)
                    ->sum('cantidad');
            }
            if ($dbOrigCheck && ($sucRestoreCheck = Sucursal::on('mysql')->where('db_database', $dbOrigCheck)->first())) {
                SucursalTenantService::conectar($sucRestoreCheck);
            }
            if ($stockLibreEnBoveda < $diferencia) {
                $mensajeInsuficiente = "No hay suficientes ejemplares de Â«{$nombrePieza}Â» disponibles en bÃ³veda (disponibles adicionales: {$stockLibreEnBoveda}).";
                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $mensajeInsuficiente,
                    ], 422);
                }

                return back()->with('error', $mensajeInsuficiente);
            }

            DB::transaction(function () use ($varianteSkuId, $diferencia, $expiraEn, &$idsReservasSesion): void {
                $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
                $clienteIdRem = $carritoBd?->cliente_id;
                // [SYNC_CARRITO_TENANT_ANTES_RESERVA]
                $porDescontar = $diferencia;

                $existencias = Existencia::where('variante_sku_id', $varianteSkuId)
                    ->where('cantidad', '>', 0)
                    ->orderByDesc('cantidad')
                    ->lockForUpdate()
                    ->get();

                $totalBloqueado = (int) $existencias->sum('cantidad');
                if ($totalBloqueado < $diferencia) {
                    throw new RuntimeException('No hay suficiente stock en bÃ³veda para incrementar la cantidad.');
                }

                foreach ($existencias as $existencia) {
                    if ($porDescontar <= 0) {
                        break;
                    }

                    $descuentoSucursal = min((int) $existencia->cantidad, $porDescontar);
                    $existencia->decrement('cantidad', $descuentoSucursal);
                    DB::connection('mysql')
                        ->table('existencias')
                        ->where('variante_sku_id', $varianteId)
                        ->where('cantidad', '>=', $descuentoSucursal)
                        ->limit(1)
                        ->decrement('cantidad', $descuentoSucursal);
                    $porDescontar -= $descuentoSucursal;

                    $reserva = ReservaStock::create([
                        'existencia_id' => $existencia->id,
                        'pedido_id' => null,
                        'carrito_id' => $carritoBd?->id,
                        'cantidad' => $descuentoSucursal,
                        'expira_en' => $expiraEn,
                        'estado' => 'activa',
                    ]);

                    $idsReservasSesion[] = (int) $reserva->id;
                }
            });
        } else {
            // Liberar unidades de vuelta a existencias
            $unidadesALiberar = abs($diferencia);

            DB::transaction(function () use ($varianteSkuId, $unidadesALiberar, &$idsReservasSesion): void {
                $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
                $clienteIdRem = $carritoBd?->cliente_id;
                // [SYNC_CARRITO_TENANT_ANTES_RESERVA]
                $porLiberar = $unidadesALiberar;

                $reservasActivas = ReservaStock::with('existencia')
                    ->where('estado', 'activa')
                    ->whereHas('existencia', fn ($q) => $q->where('variante_sku_id', $varianteSkuId))
                    ->where(function ($q) use ($idsReservasSesion, $carritoBd): void {
                        if (! empty($idsReservasSesion)) {
                            $q->whereIn('id', $idsReservasSesion);
                        }
                        if ($carritoBd) {
                            $q->orWhere('carrito_id', $carritoBd->id);
                        }
                    })
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                $idsRemover = [];

                foreach ($reservasActivas as $reserva) {
                    if ($porLiberar <= 0) {
                        break;
                    }

                    $liberarDeEsta = min((int) $reserva->cantidad, $porLiberar);
                    $existencia = Existencia::lockForUpdate()->find($reserva->existencia_id);
                    if ($existencia) {
                        $existencia->increment('cantidad', $liberarDeEsta);
                    }

                    if ($liberarDeEsta >= (int) $reserva->cantidad) {
                        $reserva->update(['estado' => 'liberada']);
                        $idsRemover[] = (int) $reserva->id;
                    } else {
                        $reserva->decrement('cantidad', $liberarDeEsta);
                    }

                    $porLiberar -= $liberarDeEsta;
                }

                if (! empty($idsRemover)) {
                    $idsReservasSesion = array_values(array_diff($idsReservasSesion, $idsRemover));
                }
            });
        }

        $carrito[$varianteSkuId] = $nuevaCantidad;
        session([
            'carrito_archivum' => $carrito,
            'carrito_reservas_ids' => array_values(array_unique($idsReservasSesion)),
        ]);

        $this->sincronizarCarritoBaseDatos($carrito);
        Cache::forget('archivum_existencias_arr_v2');

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => "Cantidad de Â«{$nombrePieza}Â» actualizada a {$nuevaCantidad} unidades.",
                'carrito' => self::obtenerEstadoCarrito(),
            ]);
        }

        return back()->with('status', "Cantidad de Â«{$nombrePieza}Â» actualizada a {$nuevaCantidad}.");
    }

    /**
     * Elimina un artÃ­culo del carrito de adquisiciones y libera de inmediato
     * su stock reservado de vuelta a la tabla `existencias`.
     */
    public function remover(Request $request, int $varianteSkuId): RedirectResponse|JsonResponse
    {
        if (! auth()->check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'unauthenticated',
                    'message' => 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.',
                    'login_url' => route('login'),
                    'redirect' => route('login'),
                ], 401);
            }

            session(['url.intended' => url()->previous() ?: route('public.home')]);

            return redirect()->route('login')
                ->with('status', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.')
                ->with('auth_notice', 'Inicia sesiÃ³n o regÃ­strate para agregar productos al carrito.');
        }

        self::liberarReservasExpiradas();

        /** @var array<int, int> $carrito */
        $carrito = session('carrito_archivum', []);
        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));

        $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
        $clienteIdRem = $carritoBd?->cliente_id;
        // [SYNC_CARRITO_TENANT_ANTES_RESERVA]
        $idsLiberados = [];
        $dbOrigRem = config('database.connections.sucursal.database');

        foreach (Sucursal::on('mysql')->whereNotNull('db_database')->get() as $sucRem) {
            SucursalTenantService::conectar($sucRem);

            DB::connection('sucursal')->transaction(function () use ($varianteSkuId, $idsReservasSesion, &$idsLiberados): void {
                $carritoIdLocalRem = ! empty($clienteIdRem)
                    ? DB::connection('sucursal')->table('carritos')->where('cliente_id', $clienteIdRem)->value('id')
                    : null;

                $reservasLiberar = ReservaStock::with('existencia')
                    ->where('estado', 'activa')
                    ->whereHas('existencia', fn ($q) => $q->where('variante_sku_id', $varianteSkuId))
                    ->where(function ($q) use ($idsReservasSesion, $carritoIdLocalRem): void {
                        if (! empty($idsReservasSesion)) {
                            $q->whereIn('id', $idsReservasSesion);
                        }
                        if ($carritoIdLocalRem) {
                            $q->orWhere('carrito_id', $carritoIdLocalRem);
                        }
                    })
                    ->lockForUpdate()
                    ->get();

                foreach ($reservasLiberar as $reserva) {
                    $existencia = Existencia::lockForUpdate()->find($reserva->existencia_id);
                    if ($existencia) {
                        $existencia->increment('cantidad', $reserva->cantidad);
                        DB::connection('mysql')
                            ->table('existencias')
                            ->where('variante_sku_id', $existencia->variante_sku_id)
                            ->limit(1)
                            ->increment('cantidad', $reserva->cantidad);

                        $piezaUnica = PiezaUnica::where('existencia_id', $existencia->id)
                            ->where('estado', 'reservada')
                            ->lockForUpdate()
                            ->first();

                        if ($piezaUnica) {
                            $piezaUnica->update(['estado' => 'disponible']);
                        }
                    }

                    $reserva->update(['estado' => 'liberada']);
                    $idsLiberados[] = (int) $reserva->id;
                }
            });
        }

        if ($dbOrigRem && ($sucRestoreRem = Sucursal::on('mysql')->where('db_database', $dbOrigRem)->first())) {
            SucursalTenantService::conectar($sucRestoreRem);
        }

        if (! empty($idsLiberados)) {
            $idsReservasSesion = array_values(array_diff($idsReservasSesion, $idsLiberados));
        }

        unset($carrito[$varianteSkuId]);
        /** @var array<int, float> $preciosCongelados */
        $preciosCongelados = (array) session('carrito_precios_congelados', []);
        unset($preciosCongelados[$varianteSkuId]);

        session([
            'carrito_archivum' => $carrito,
            'carrito_precios_congelados' => $preciosCongelados,
            'carrito_reservas_ids' => $idsReservasSesion,
        ]);

        if (empty($carrito)) {
            session()->forget(['carrito_expira_en', 'carrito_reservas_ids', 'carrito_precios_congelados']);
        }

        $this->sincronizarCarritoBaseDatos($carrito);
        Cache::forget('archivum_existencias_arr_v2');

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'carrito' => self::obtenerEstadoCarrito(),
            ]);
        }

        return back()
            ->with('status', 'Producto eliminado de tu Carrito de Compras y stock restaurado en el catÃ¡logo.')
            ->with('abrir_carrito', true);
    }

    /**
     * Libera de forma inmediata Ãºnicamente las reservas de Piezas Ãšnicas (5 minutos)
     * cuando su temporizador llega a cero, conservando intactos los Productos Comunes
     * que tienen vigencia de 7 dÃ­as en el carrito.
     */
    public function expirarReservas(Request $request): RedirectResponse|JsonResponse
    {
        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
        /** @var array<int, int> $carritoActual */
        $carritoActual = (array) session('carrito_archivum', []);

        $variantesUnicasIds = [];
        if (! empty($carritoActual)) {
            $variantesEnCarrito = VarianteSku::with(['producto.coleccionable', 'existencias'])
                ->whereIn('id', array_map('intval', array_keys($carritoActual)))
                ->get();

            foreach ($variantesEnCarrito as $varItem) {
                $cant = (int) ($carritoActual[$varItem->id] ?? 0);
                if (self::esVariantePiezaUnica($varItem, $cant)) {
                    $variantesUnicasIds[] = (int) $varItem->id;
                }
            }
        }

        $idsReservasExpiradas = [];

        $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
        $clienteIdRem = $carritoBd?->cliente_id;
        // [SYNC_CARRITO_TENANT_ANTES_RESERVA]
        $dbOrigExp = config('database.connections.sucursal.database');

        foreach (Sucursal::on('mysql')->whereNotNull('db_database')->get() as $sucExp) {
            SucursalTenantService::conectar($sucExp);

            DB::connection('sucursal')->transaction(function () use ($idsReservasSesion, $carritoBd, $variantesUnicasIds, &$idsReservasExpiradas): void {
                if (! empty($idsReservasSesion) || $carritoBd) {
                    $reservas = ReservaStock::with('existencia')
                        ->where('estado', 'activa')
                        ->where(function ($q) use ($idsReservasSesion, $carritoBd): void {
                            if (! empty($idsReservasSesion)) {
                                $q->whereIn('id', $idsReservasSesion);
                            }
                            if ($carritoBd) {
                                $q->orWhere('carrito_id', $carritoBd->id);
                            }
                        })
                        ->lockForUpdate()
                        ->get();

                    foreach ($reservas as $reserva) {
                        $existencia = $reserva->existencia ?? Existencia::lockForUpdate()->find($reserva->existencia_id);
                        $varId = (int) ($existencia?->variante_sku_id ?? 0);

                        $esReservaDePiezaUnica = in_array($varId, $variantesUnicasIds, true)
                            || ($reserva->expira_en instanceof Carbon && $reserva->expira_en->lte(now()->addMinutes(15)));
                        $yaVencio = $reserva->expira_en instanceof Carbon && $reserva->expira_en->lte(now());

                        if (! $esReservaDePiezaUnica && ! $yaVencio) {
                            continue;
                        }

                        if ($existencia) {
                            $existenciaLocked = Existencia::lockForUpdate()->find($existencia->id);
                            if ($existenciaLocked) {
                                $existenciaLocked->increment('cantidad', $reserva->cantidad);
                                DB::connection('mysql')
                                    ->table('existencias')
                                    ->where('variante_sku_id', $existencia->variante_sku_id)
                                    ->limit(1)
                                    ->increment('cantidad', $reserva->cantidad);
                            }

                            $piezaUnica = PiezaUnica::where('existencia_id', $existencia->id)
                                ->where('estado', 'reservada')
                                ->lockForUpdate()
                                ->first();

                            if ($piezaUnica) {
                                $piezaUnica->update(['estado' => 'disponible']);
                            }
                        }

                        $reserva->update(['estado' => 'expirada']);
                        $idsReservasExpiradas[] = (int) $reserva->id;
                    }
                }
            });
        }

        if ($dbOrigExp && ($sucRestoreExp = Sucursal::on('mysql')->where('db_database', $dbOrigExp)->first())) {
            SucursalTenantService::conectar($sucRestoreExp);
        }

        // Retirar del carrito en sesiÃ³n Ãºnicamente las Piezas Ãšnicas expiradas, conservando los Productos Comunes (7 dÃ­as)
        foreach ($variantesUnicasIds as $varUnicaId) {
            unset($carritoActual[$varUnicaId]);
        }

        $idsReservasRestantes = array_values(array_diff($idsReservasSesion, $idsReservasExpiradas));
        session()->forget('carrito_expira_en');

        if (empty($carritoActual)) {
            session()->forget(['carrito_archivum', 'carrito_reservas_ids']);
            $this->sincronizarCarritoBaseDatos([]);
        } else {
            session([
                'carrito_archivum' => $carritoActual,
                'carrito_reservas_ids' => $idsReservasRestantes,
            ]);
            $this->sincronizarCarritoBaseDatos($carritoActual);
        }

        self::liberarReservasExpiradas();

        $mensaje = empty($carritoActual)
            ? 'El temporizador de 5 minutos ha expirado por inactividad. Las piezas Ãºnicas fueron liberadas y devueltas al catÃ¡logo.'
            : 'El temporizador de 5 minutos para tus Piezas Ãšnicas ha expirado y regresaron al catÃ¡logo. Tus Productos Regulares continÃºan guardados por 7 dÃ­as.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'expired',
                'message' => $mensaje,
                'carrito' => self::obtenerEstadoCarrito(),
            ]);
        }

        return redirect()->route('public.home')->with('warning', $mensaje);
    }

    /**
     * Muestra la pantalla de Checkout y Pasarela de Pago Simulada.
     * Si el cliente tiene artÃ­culos en custodia pero no ha iniciado sesiÃ³n,
     * se intercepta el acceso y se redirige a autenticaciÃ³n para proteger el lote.
     */
    public function checkout(): View|RedirectResponse
    {
        $estadoCarrito = self::obtenerEstadoCarrito();

        if (! auth()->check()) {
            if (! empty($estadoCarrito['items'])) {
                session(['url.intended' => route('checkout.index')]);

                return redirect()->route('public.home', ['login' => '1', 'intended' => 'checkout'])
                    ->with('warning', 'IdentificaciÃ³n requerida: Inicia sesiÃ³n o crea tu cuenta para formalizar la adquisiciÃ³n notariada de tus piezas reservadas.');
            }

            return view('public.checkout', [
                'carrito' => $estadoCarrito,
                'usuario' => null,
            ]);
        }

        return view('public.checkout', [
            'carrito' => $estadoCarrito,
            'usuario' => auth()->user(),
        ]);
    }

    /**
     * Procesa la compra con la Pasarela de Pago Simulada (acepta cualquier nÃºmero de tarjeta
     * en modo prueba/simulaciÃ³n), confirma las reservas activas de stock, genera el Pedido,
     * el Pago aprobado y el EnvÃ­o con rastreo.
     */
    public function procesarPago(Request $request): RedirectResponse
    {
        if (! auth()->check()) {
            session(['url.intended' => route('checkout.index')]);

            return redirect()->route('public.home', ['login' => '1', 'intended' => 'checkout'])
                ->with('warning', 'Debes iniciar sesiÃ³n para procesar la adquisiciÃ³n.');
        }

        $teniaItemsEnSesion = ! empty(session('carrito_archivum', []));
        $estadoCarrito = self::obtenerEstadoCarrito();

        if (empty($estadoCarrito['items'])) {
            if ($teniaItemsEnSesion) {
                $mensajeExpirado = 'TransacciÃ³n bloqueada: Tu reserva temporal de 5 minutos ha expirado por inactividad y el stock fue devuelto al catÃ¡logo.';

                return back()
                    ->withInput()
                    ->with('error', $mensajeExpirado)
                    ->withErrors(['stock' => $mensajeExpirado]);
            }

            return redirect()->route('public.home')->with('warning', 'Tu Carrito de Compras estÃ¡ vacÃ­o. Selecciona al menos un producto antes de continuar.');
        }

        $validated = $request->validate([
            'nombre_completo' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'regex:/^[0-9]+$/', 'digits_between:7,15'],
            'calle' => ['required', 'string', 'max:200'],
            'colonia' => ['nullable', 'string', 'max:120'],
            'ciudad' => ['required', 'string', 'max:120'],
            'estado' => ['required', 'string', 'max:120'],
            'codigo_postal' => ['required', 'string', 'regex:/^[0-9]+$/', 'digits:5'],
            'nombre_titular' => ['required', 'string', 'max:150'],
            // En modo simulaciÃ³n acepta cualquier nÃºmero de tarjeta ingresado por el usuario
            'numero_tarjeta' => ['required', 'string', 'min:4', 'max:35'],
            'expiracion' => ['required', 'string', 'max:10'],
            'cvv' => ['required', 'string', 'regex:/^[0-9]+$/', 'digits_between:3,4'],
        ], [
            'telefono.regex' => 'Este campo solo acepta números, no se permiten letras.',
            'telefono.digits_between' => 'El teléfono debe contener entre 7 y 15 dígitos numéricos.',
            'codigo_postal.regex' => 'Este campo solo acepta números, no se permiten letras.',
            'codigo_postal.digits' => 'El código postal debe tener exactamente 5 dígitos numéricos.',
            'cvv.regex' => 'Este campo solo acepta números, no se permiten letras.',
            'cvv.digits_between' => 'El CVV debe contener 3 o 4 dígitos numéricos.',
        ]);

        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));
        $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
        $clienteIdRem = $carritoBd?->cliente_id;
        // [SYNC_CARRITO_TENANT_ANTES_RESERVA]

        // ValidaciÃ³n estricta de disponibilidad de inventario y preventas antes de procesar el pago
        foreach ($estadoCarrito['items'] as $linea) {
            $variante = VarianteSku::with('producto')->find($linea['variante_sku_id']);
            if ($variante?->producto && self::esPiezaPreventa($variante->producto, $variante)) {
                try {
                    app(PreventaService::class)->validarCupoPreventa($variante->producto->id, (int) $linea['cantidad']);
                } catch (RuntimeException $e) {
                    return back()
                        ->withInput()
                        ->with('error', $e->getMessage())
                        ->withErrors(['stock' => $e->getMessage()]);
                }
            }

            $cantidadYaReservada = 0;
            if (! empty($idsReservasSesion) || $carritoBd) {
                $cantidadYaReservada = (int) ReservaStock::where('estado', 'activa')
                    ->whereHas('existencia', fn ($q) => $q->where('variante_sku_id', $linea['variante_sku_id']))
                    ->where(function ($q) use ($idsReservasSesion, $carritoBd): void {
                        if (! empty($idsReservasSesion)) {
                            $q->whereIn('id', $idsReservasSesion);
                        }
                        if ($carritoBd) {
                            $q->orWhere('carrito_id', $carritoBd->id);
                        }
                    })
                    ->sum('cantidad');
            }

            $faltanteSinReserva = max(0, (int) $linea['cantidad'] - $cantidadYaReservada);

            if ($faltanteSinReserva > 0) {
                $stockEnBoveda = (int) Existencia::where('variante_sku_id', $linea['variante_sku_id'])->sum('cantidad');

                if ($stockEnBoveda <= 0 || $stockEnBoveda < $faltanteSinReserva) {
                    /** @var array<int, int> $carritoActual */
                    $carritoActual = session('carrito_archivum', []);
                    $totalRealDisponible = $cantidadYaReservada + max(0, $stockEnBoveda);
                    if ($totalRealDisponible <= 0) {
                        unset($carritoActual[(int) $linea['variante_sku_id']]);
                    } else {
                        $carritoActual[(int) $linea['variante_sku_id']] = $totalRealDisponible;
                    }
                    session(['carrito_archivum' => $carritoActual]);
                    $this->sincronizarCarritoBaseDatos($carritoActual);

                    $mensajeErrorStock = "TransacciÃ³n bloqueada: El producto Â«{$linea['nombre']}Â» no se encuentra disponible en bÃ³veda (stock agotado o insuficiente).";

                    return back()
                        ->withInput()
                        ->with('error', $mensajeErrorStock)
                        ->withErrors(['stock' => $mensajeErrorStock]);
                }
            }
        }

        // 1 y 2. Resolver/crear Cliente y Dirección en `mysql` antes de la transacción en `sucursal`
        // para que ambos registros queden confirmados (committed) y visibles entre conexiones.
        $partesNombre = explode(' ', trim($validated['nombre_completo']), 2);
        $nombre = $partesNombre[0];
        $apellidos = $partesNombre[1] ?? 'Coleccionista';

        [$cliente, $direccion] = DB::connection('mysql')->transaction(function () use ($validated, $nombre, $apellidos): array {
            $cliente = null;
            if (auth()->check()) {
                $cliente = Cliente::on('mysql')->where('usuario_id', auth()->id())->first();
            }
            if (! $cliente) {
                $cliente = Cliente::on('mysql')->firstOrCreate(
                    ['email' => Str::lower($validated['email'])],
                    [
                        'usuario_id' => auth()->id(),
                        'nombre' => $nombre,
                        'apellidos' => $apellidos,
                        'telefono' => $validated['telefono'] ?? null,
                    ]
                );
            }

            $direccion = Direccion::on('mysql')->create([
                'cliente_id' => $cliente->id,
                'alias' => 'Entrega Custodiada',
                'calle' => $validated['calle'],
                'numero_exterior' => 'S/N',
                'colonia' => $validated['colonia'] ?? 'Centro',
                'municipio' => $validated['ciudad'],
                'estado' => $validated['estado'],
                'codigo_postal' => $validated['codigo_postal'],
                'pais' => 'México',
                'predeterminada' => true,
            ]);

            return [$cliente, $direccion];
        });

        $connPedido = app()->environment('testing')
            ? (string) config('database.default', 'sqlite')
            : 'sucursal';

        // Sincronizar usuario, cliente y dirección en la conexión `sucursal` cuando apunta a otra BD física
        if (! app()->environment('testing')) {
            $mysqlDb = (string) config('database.connections.mysql.database', '');
            $sucursalDb = (string) config('database.connections.sucursal.database', '');

            if ($sucursalDb !== '' && $sucursalDb !== $mysqlDb) {
                try {
                    if (! empty($cliente->usuario_id) && Schema::connection('sucursal')->hasTable('usuarios')) {
                        $usuarioRaw = DB::connection('mysql')->table('usuarios')->where('id', $cliente->usuario_id)->first();
                        if ($usuarioRaw) {
                            DB::connection('sucursal')->table('usuarios')->updateOrInsert(['id' => $usuarioRaw->id], (array) $usuarioRaw);
                        }
                    }

                    if (Schema::connection('sucursal')->hasTable('clientes')) {
                        $clienteRaw = DB::connection('mysql')->table('clientes')->where('id', $cliente->id)->first();
                        if ($clienteRaw) {
                            DB::connection('sucursal')->table('clientes')->updateOrInsert(['id' => $clienteRaw->id], (array) $clienteRaw);
                        }
                    }

                    if (Schema::connection('sucursal')->hasTable('direcciones')) {
                        $direccionRaw = DB::connection('mysql')->table('direcciones')->where('id', $direccion->id)->first();
                        if ($direccionRaw) {
                            DB::connection('sucursal')->table('direcciones')->updateOrInsert(['id' => $direccionRaw->id], (array) $direccionRaw);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('[CheckoutProcesarPago] No se pudo sincronizar cliente/dirección en sucursal: '.$e->getMessage());
                }
            }
        }

        // Validar explícitamente que `direccion_envio_id` exista en `direcciones` en la conexión donde se inserta `pedidos`
        $direccionEnvioId = null;
        if (
            $direccion->id
            && Schema::connection($connPedido)->hasTable('direcciones')
            && DB::connection($connPedido)->table('direcciones')->where('id', $direccion->id)->exists()
        ) {
            $direccionEnvioId = (int) $direccion->id;
        }

        /** @var Pedido $pedido */
        $pedido = DB::connection($connPedido)->transaction(function () use ($validated, $estadoCarrito, $request, $idsReservasSesion, $carritoBd, $cliente, $direccionEnvioId): Pedido {
            // 3. Crear Pedido pagado con `direccion_envio_id` validado en la conexión activa (o null si no existe)
            $folio = 'ARC-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));
            $pedido = Pedido::create([
                'folio' => $folio,
                'cliente_id' => $cliente->id,
                'direccion_envio_id' => $direccionEnvioId,
                'estatus' => 'pagado',
                'subtotal' => $estadoCarrito['subtotal'],
                'descuento' => 0,
                'total' => $estadoCarrito['total'],
            ]);

            $sucursalOrigen = Sucursal::where('activa', true)->first();

            // 4. Crear DetallePedido, confirmar reservas activas y descontar cualquier remanente no reservado
            foreach ($estadoCarrito['items'] as $linea) {
                DetallePedido::create([
                    'pedido_id' => $pedido->id,
                    'variante_sku_id' => $linea['variante_sku_id'],
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio'],
                    'subtotal' => $linea['subtotal'],
                ]);

                $porCubrir = (int) $linea['cantidad'];

                if (! empty($idsReservasSesion) || $carritoBd) {
                    $reservasActivas = ReservaStock::where('estado', 'activa')
                        ->whereHas('existencia', fn ($q) => $q->where('variante_sku_id', $linea['variante_sku_id']))
                        ->where(function ($q) use ($idsReservasSesion, $carritoBd): void {
                            if (! empty($idsReservasSesion)) {
                                $q->whereIn('id', $idsReservasSesion);
                            }
                            if ($carritoBd) {
                                $q->orWhere('carrito_id', $carritoBd->id);
                            }
                        })
                        ->lockForUpdate()
                        ->get();

                    foreach ($reservasActivas as $reserva) {
                        $reserva->update([
                            'pedido_id' => $pedido->id,
                            'estado' => 'confirmada',
                            'expira_en' => null,
                        ]);

                        PiezaUnica::where('existencia_id', $reserva->existencia_id)
                            ->whereIn('estado', ['reservada', 'disponible'])
                            ->update(['estado' => 'vendida']);

                        $porCubrir -= (int) $reserva->cantidad;
                    }
                }

                // Si alguna cantidad no provenÃ­a de una reserva previa (ej. sesiÃ³n inyectada en test), descontar de existencias
                if ($porCubrir > 0) {
                    $existencias = Existencia::where('variante_sku_id', $linea['variante_sku_id'])
                        ->where('cantidad', '>', 0)
                        ->orderByDesc('cantidad')
                        ->lockForUpdate()
                        ->get();

                    foreach ($existencias as $existencia) {
                        if ($porCubrir <= 0) {
                            break;
                        }
                        $descuentoSucursal = min((int) $existencia->cantidad, $porCubrir);
                        $existencia->decrement('cantidad', $descuentoSucursal);
                        if (! app()->environment('testing') && config('database.connections.sucursal.database') !== config('database.connections.mysql.database')) {
                            DB::connection('mysql')
                                ->table('existencias')
                                ->where('variante_sku_id', $linea['variante_sku_id'])
                                ->where('cantidad', '>=', $descuentoSucursal)
                                ->limit(1)
                                ->decrement('cantidad', $descuentoSucursal);
                        }
                        $porCubrir -= $descuentoSucursal;

                        PiezaUnica::where('existencia_id', $existencia->id)
                            ->whereIn('estado', ['reservada', 'disponible'])
                            ->update(['estado' => 'vendida']);
                    }
                }
            }

            // 5. Registrar Pago aprobado en modo simulaciÃ³n con cualquier tarjeta ingresada
            $digitosLimpios = preg_replace('/\D/', '', $validated['numero_tarjeta']) ?: '4242';
            $ultimosCuatro = substr(str_pad($digitosLimpios, 4, '0', STR_PAD_LEFT), -4);
            $codigoAutorizacion = 'SIM-AUTH-'.random_int(100000, 999999);
            $referenciaPasarela = 'PAS-ARC-'.strtoupper(Str::random(8));

            $pago = Pago::create([
                'pedido_id' => $pedido->id,
                'metodo' => 'tarjeta',
                'metodo_pago' => 'tarjeta',
                'monto' => $estadoCarrito['total'],
                'estatus' => 'aprobado',
                'referencia_bancaria' => $referenciaPasarela,
                'pagado_en' => now(),
            ]);

            DetallePago::create([
                'pago_id' => $pago->id,
                'referencia_externa' => $referenciaPasarela,
                'ultimos_digitos' => $ultimosCuatro,
                'autorizacion' => $codigoAutorizacion,
                'respuesta_pasarela' => [
                    'modo' => 'SIMULACION_PRUEBA',
                    'titular' => $validated['nombre_titular'],
                    'terminacion_tarjeta' => $ultimosCuatro,
                    'codigo_autorizacion' => $codigoAutorizacion,
                    'mensaje' => 'TransacciÃ³n aprobada satisfactoriamente por Pasarela Simulada ARCHIVUM.',
                ],
            ]);

            // 6. Inicializar el EnvÃ­o y el primer hito de seguimiento ("BÃ³veda Preparando Lote")
            $guia = 'GUA-ARC-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
            $envio = Envio::create([
                'pedido_id' => $pedido->id,
                'sucursal_id' => $sucursalOrigen?->id,
                'paqueteria' => 'Custodia Climatizada ARCHIVUM',
                'numero_guia' => $guia,
                'estado_actual' => 'en_preparacion',
                'estatus' => 'preparando',
                'fecha_estimada_entrega' => now()->addDays(3),
            ]);

            foreach ($pedido->detalles as $detallePedido) {
                DetalleEnvio::create([
                    'envio_id' => $envio->id,
                    'detalle_pedido_id' => $detallePedido->id,
                    'cantidad' => $detallePedido->cantidad,
                ]);
            }

            $etapaInicial = self::ETAPAS_RASTREO['en_preparacion'];
            HistorialEnvio::create([
                'envio_id' => $envio->id,
                'estado' => 'en_preparacion',
                'ubicacion' => $etapaInicial['ubicacion'],
                'descripcion' => $etapaInicial['descripcion'],
                'created_at' => now(),
            ]);

            Bitacora::create([
                'usuario_id' => auth()->id(),
                'accion' => 'CHECKOUT_SIMULADO_EXITOSO',
                'tabla_afectada' => 'pedidos',
                'registro_id' => $pedido->id,
                'detalle' => [
                    'folio' => $pedido->folio,
                    'total' => $pedido->total,
                    'ultimos_digitos' => $ultimosCuatro,
                    'numero_guia' => $guia,
                ],
                'ip' => $request->ip() ?? '127.0.0.1',
                'created_at' => now(),
            ]);

            return $pedido;
        });

        // Evaluar si con esta compra el cliente alcanzÃ³ las 5 compras para convertirse en Cliente Frecuente VIP
        if ($pedido->cliente) {
            app(PromocionDescuentoService::class)->sincronizarMembresiaPorCompras($pedido->cliente);
        }

        // 7. Limpiar el carrito y las referencias de reserva temporal en la sesiÃ³n del cliente
        session()->forget(['carrito_archivum', 'carrito_precios_congelados', 'carrito_reservas_ids', 'carrito_expira_en']);
        $this->sincronizarCarritoBaseDatos([]);

        $pedidosRecientes = session('pedidos_recientes', []);
        $pedidosRecientes[] = $pedido->id;
        session(['pedidos_recientes' => array_values(array_unique($pedidosRecientes))]);

        return redirect()
            ->route('checkout.confirmacion', $pedido)
            ->with('pago_exitoso', true)
            ->with('status', "Â¡Pago Exitoso! Tu adquisiciÃ³n con folio {$pedido->folio} ha sido aprobada y registrada.");
    }

    /**
     * Muestra la pantalla de confirmaciÃ³n de pago exitoso y el panel interactivo
     * de seguimiento del paquete (rastreo de envÃ­o en tiempo real).
     */
    public function confirmacion(Pedido $pedido): View
    {
        app(EnvioService::class)->sincronizarAvancePorTiempo($pedido);
        $pedido->refresh();

        $pedido->load([
            'cliente',
            'direccionEnvio',
            'detalles.varianteSku.producto',
            'detalles.devoluciones',
            'devoluciones.detallePedido.varianteSku.producto',
            'pagos.detalles',
            'envios.historial' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
        ]);

        return view('public.confirmacion-pedido', [
            'pedido' => $pedido,
            'envio' => $pedido->envios->first(),
            'pago' => $pedido->pagos->first(),
            'etapasRastreo' => self::ETAPAS_RASTREO,
            'motivosDevolucion' => Devolucion::MOTIVOS_CATALOGO,
        ]);
    }

    /**
     * Simula interactivamente el avance del paquete a la siguiente etapa (o a una etapa especÃ­fica)
     * para que el cliente pueda visualizar el flujo completo desde su panel.
     */
    public function simularAvanceEnvio(Request $request, Pedido $pedido): RedirectResponse
    {
        /** @var Envio|null $envio */
        $envio = $pedido->envios()->first();

        if (! $envio) {
            return back()->with('warning', 'Este pedido no cuenta con una guÃ­a de envÃ­o asociada.');
        }

        $ordenEtapas = array_keys(self::ETAPAS_RASTREO);
        $etapaSolicitada = $request->string('etapa')->toString();

        if ($etapaSolicitada !== '' && isset(self::ETAPAS_RASTREO[$etapaSolicitada])) {
            $nuevaEtapa = $etapaSolicitada;
        } else {
            $indiceActual = array_search($envio->estado_actual, $ordenEtapas, true);
            $siguienteIndice = ($indiceActual === false) ? 0 : min($indiceActual + 1, count($ordenEtapas) - 1);
            $nuevaEtapa = $ordenEtapas[$siguienteIndice];
        }

        $metaEtapa = self::ETAPAS_RASTREO[$nuevaEtapa];

        DB::transaction(function () use ($pedido, $envio, $nuevaEtapa, $metaEtapa): void {
            $estatusEnvio = match ($nuevaEtapa) {
                'en_preparacion' => 'preparando',
                'en_transito', 'en_camino' => 'en_transito',
                'entregado' => 'entregado',
                default => 'preparando',
            };

            $envio->update([
                'estado_actual' => $nuevaEtapa,
                'estatus' => $estatusEnvio,
                'enviado_en' => in_array($nuevaEtapa, ['en_camino', 'entregado'], true) ? ($envio->enviado_en ?? now()) : $envio->enviado_en,
                'entregado_en' => $nuevaEtapa === 'entregado' ? ($envio->entregado_en ?? now()) : null,
            ]);

            $nuevoEstatusPedido = match ($nuevaEtapa) {
                'entregado' => 'entregado',
                'en_camino' => 'enviado',
                default => $pedido->estatus === 'pendiente' ? 'pendiente' : 'pagado',
            };

            if ($pedido->estatus !== 'cancelado') {
                $pedido->update(['estatus' => $nuevoEstatusPedido]);
            }

            $yaExisteHito = HistorialEnvio::query()
                ->where('envio_id', $envio->id)
                ->where('estado', $nuevaEtapa)
                ->exists();

            if (! $yaExisteHito) {
                HistorialEnvio::create([
                    'envio_id' => $envio->id,
                    'estado' => $nuevaEtapa,
                    'ubicacion' => $metaEtapa['ubicacion'],
                    'descripcion' => $metaEtapa['descripcion'],
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with('status', "Estado del envÃ­o actualizado a: Â«{$metaEtapa['titulo']}Â».");
    }

    /**
     * Panel del cliente: historial de adquisiciones, seguimiento interactivo de envÃ­os
     * y notificaciones de Preventas Exclusivas para Clientes Frecuentes (5+ compras).
     */
    public function misPedidos(): View
    {
        $pedidos = collect();
        $clienteActual = null;

        if (auth()->check() && Schema::hasTable('clientes')) {
            $clienteActual = Cliente::with(['pedidos', 'clienteFrecuente'])->where('usuario_id', auth()->id())->first();
        }

        $idsSesion = session('pedidos_recientes', []);
        $clienteId = $clienteActual?->id;

        if ($clienteId || ! empty($idsSesion)) {
            $sucursalesActivas = ! app()->environment('testing')
                ? SucursalTenantService::obtenerSucursalesActivasConBd()
                : collect([null]);

            $envioService = app(EnvioService::class);
            $vistos = [];

            foreach ($sucursalesActivas as $suc) {
                $connName = $suc !== null
                    ? SucursalTenantService::obtenerNombreConexion($suc)
                    : 'sucursal';

                if (! Schema::connection($connName)->hasTable('pedidos')) {
                    continue;
                }

                $lote = Pedido::on($connName)->with([
                    'detalles.varianteSku.producto',
                    'detalles.devoluciones',
                    'devoluciones.detallePedido.varianteSku.producto',
                    'envios.historial' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
                    'pagos',
                ])
                    ->where(function ($q) use ($clienteId, $idsSesion): void {
                        if ($clienteId) {
                            $q->where('cliente_id', $clienteId);
                        }
                        if (! empty($idsSesion)) {
                            $q->orWhereIn('id', $idsSesion);
                        }
                    })
                    ->latest()
                    ->get();

                foreach ($lote as $pedidoActivo) {
                    $clave = $pedidoActivo->folio ?: ('id_'.$pedidoActivo->id);
                    if (isset($vistos[$clave])) {
                        continue;
                    }
                    $vistos[$clave] = true;

                    if (! in_array($pedidoActivo->estatus, ['cancelado', 'entregado'], true)) {
                        $envioService->sincronizarAvancePorTiempo($pedidoActivo);
                        $pedidoActivo->refresh();
                        $pedidoActivo->load([
                            'envios.historial' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
                            'pagos',
                        ]);
                    }

                    $pedidos->push($pedidoActivo);
                }
            }

            $pedidos = $pedidos->sortByDesc('created_at')->values();
        }

        $esClienteFrecuente = $clienteActual?->esClienteFrecuente() ?? false;
        $totalComprasCliente = $clienteActual?->totalComprasRealizadas() ?? 0;
        $comprasRestantesFrecuente = $clienteActual
            ? $clienteActual->comprasRestantesParaFrecuente()
            : Cliente::COMPRAS_MINIMAS_FRECUENTE;

        if ($clienteActual !== null && $esClienteFrecuente) {
            app(PromocionDescuentoService::class)->sincronizarMembresiaPorCompras($clienteActual);
        }

        $promocionesPreventa = collect();
        if (Schema::hasTable('promociones')) {
            $queryPromos = Promocion::query()->where('activa', true);
            if (Schema::hasColumn('promociones', 'producto_id')) {
                $queryPromos->with([
                    'producto.catalogo',
                    'producto.libro',
                    'producto.disco',
                    'producto.coleccionable',
                    'producto.variantesSku.existencias',
                ]);
            }
            $promocionesPreventa = $queryPromos
                ->orderByDesc('es_preventa_exclusiva')
                ->orderBy('inicia_en')
                ->get()
                ->filter(fn (Promocion $p): bool => in_array($p->faseActual(), ['preventa_exclusiva', 'abierta_publico', 'programada'], true))
                ->values();
        }

        return view('public.mis-pedidos', [
            'pedidos' => $pedidos,
            'etapasRastreo' => self::ETAPAS_RASTREO,
            'motivosDevolucion' => Devolucion::MOTIVOS_CATALOGO,
            'clienteActual' => $clienteActual,
            'esClienteFrecuente' => $esClienteFrecuente,
            'totalComprasCliente' => $totalComprasCliente,
            'comprasRestantesFrecuente' => $comprasRestantesFrecuente,
            'promocionesPreventa' => $promocionesPreventa,
        ]);
    }

    /**
     * Registra una solicitud de devoluciÃ³n o garantÃ­a enviada por el cliente desde su historial de compras
     * o desde la vista de confirmaciÃ³n/detalle del pedido, adjuntando motivo, comentarios y fotografÃ­as de evidencia.
     */
    public function solicitarDevolucion(Request $request, int|string $pedido): RedirectResponse
    {
        $pedidoId = $pedido instanceof Pedido ? $pedido->id : (int) $pedido;
        $pedidoObj = Pedido::query()->find($pedidoId);

        if (! $pedidoObj && ! app()->environment('testing')) {
            foreach (Sucursal::on('mysql')->where('activa', true)->whereNotNull('db_database')->get() as $suc) {
                SucursalTenantService::conectar($suc);
                $encontrado = Pedido::query()->find($pedidoId);
                if ($encontrado) {
                    $pedidoObj = $encontrado;
                    break;
                }
            }
        }

        if (! $pedidoObj) {
            return back()->with('error', 'No se localizÃ³ el pedido en ninguna sucursal.');
        }

        $pedido = $pedidoObj;

        $validated = $request->validate([
            'detalle_pedido_id' => [
                'required',
                'integer',
                Rule::exists(DetallePedido::class, 'id')
                    ->where('pedido_id', $pedido->id),
            ],
            'cantidad' => ['nullable', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:255'],
            'comentarios_cliente' => ['nullable', 'string', 'max:2000'],
            'evidencias' => ['nullable', 'array', 'max:5'],
            'evidencias.*' => ['file', 'max:8192'],
            'evidencia_urls' => ['nullable', 'array', 'max:5'],
            'evidencia_urls.*' => ['nullable', 'string', 'max:500'],
        ]);

        $archivosEvidencia = [];
        if ($request->hasFile('evidencias')) {
            $archivosEvidencia = array_merge($archivosEvidencia, (array) $request->file('evidencias'));
        }
        if (! empty($validated['evidencia_urls'])) {
            foreach ($validated['evidencia_urls'] as $url) {
                if (is_string($url) && trim($url) !== '') {
                    $archivosEvidencia[] = trim($url);
                }
            }
        }

        try {
            $devolucion = app(DevolucionService::class)->solicitarDevolucionCliente(
                pedido: $pedido,
                detallePedidoId: (int) $validated['detalle_pedido_id'],
                cantidad: (int) ($validated['cantidad'] ?? 1),
                motivo: (string) $validated['motivo'],
                comentariosCliente: $validated['comentarios_cliente'] ?? null,
                archivosEvidencia: $archivosEvidencia
            );
        } catch (RuntimeException $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage())
                ->withErrors(['devolucion' => $e->getMessage()]);
        }

        return back()->with(
            'status',
            "Solicitud de devoluciÃ³n y garantÃ­a registrada con folio {$devolucion->folio_devolucion} (Estado: Pendiente de revisiÃ³n)."
        );
    }

    /**
     * Sirve los archivos pÃºblicos almacenados en `storage/app/public` (como las fotografÃ­as
     * de evidencia de devoluciones) garantizando su visualizaciÃ³n sin errores 404.
     */
    public function servirArchivoPublico(string $path): BinaryFileResponse|StreamedResponse
    {
        $rutaLimpia = ltrim(str_replace(['..', '\\'], ['', '/'], $path), '/');

        if (! Storage::disk('public')->exists($rutaLimpia)) {
            abort(404);
        }

        return Storage::disk('public')->response($rutaLimpia);
    }

    /**
     * Obtiene o crea el registro `Carrito` en base de datos para el cliente autenticado.
     */
    private function obtenerOCrearCarritoBaseDatos(): ?Carrito
    {
        if (! auth()->check() || ! Schema::hasTable('carritos') || ! Schema::hasTable('clientes')) {
            return null;
        }

        /** @var Usuario|null $user */
        $user = auth()->user();
        $cliente = Cliente::where('usuario_id', auth()->id())->first();
        if (! $cliente && $user) {
            $cliente = Cliente::create([
                'usuario_id' => $user->id,
                'nombre' => $user->nombre ?: 'Cliente',
                'apellidos' => 'Coleccionista',
                'email' => $user->email,
            ]);
        }

        if (! $cliente) {
            return null;
        }

        return Carrito::on('mysql')->firstOrCreate(['cliente_id' => $cliente->id]);
    }

    /**
     * Sincroniza el arreglo del carrito en sesiÃ³n con la tabla `carrito_items` si el usuario tiene perfil de Cliente.
     *
     * @param  array<int, int>  $carritoSesion
     */
    private function sincronizarCarritoBaseDatos(array $carritoSesion): void
    {
        $carritoBd = $this->obtenerOCrearCarritoBaseDatos();
        $clienteIdRem = $carritoBd?->cliente_id;
        // [SYNC_CARRITO_TENANT_ANTES_RESERVA]
        if (! $carritoBd) {
            return;
        }

        /** @var array<int, float> $preciosCongelados */
        $preciosCongelados = (array) session('carrito_precios_congelados', []);
        $tieneColumnaPrecioCongelado = Schema::hasTable('carrito_items')
            && Schema::hasColumn('carrito_items', 'precio_unitario_congelado');

        // Conservar cualquier precio congelado que ya existiera en BD para productos comunes vigentes
        if ($tieneColumnaPrecioCongelado) {
            $existentesBd = CarritoItem::on('mysql')->where('carrito_id', $carritoBd->id)->get();
            foreach ($existentesBd as $itemExistente) {
                $varIdExistente = (int) $itemExistente->variante_sku_id;
                if ($itemExistente->precio_unitario_congelado !== null && ! isset($preciosCongelados[$varIdExistente])) {
                    $preciosCongelados[$varIdExistente] = (float) $itemExistente->precio_unitario_congelado;
                }
            }
        }

        CarritoItem::on('mysql')->where('carrito_id', $carritoBd->id)->delete();

        if (empty($carritoSesion)) {
            return;
        }

        $variantesMap = VarianteSku::with(['producto.coleccionable', 'existencias'])
            ->whereIn('id', array_map('intval', array_keys($carritoSesion)))
            ->get()
            ->keyBy('id');

        foreach ($carritoSesion as $varianteSkuId => $cantidad) {
            $varId = (int) $varianteSkuId;
            $cantInt = (int) $cantidad;
            /** @var VarianteSku|null $variante */
            $variante = $variantesMap->get($varId);
            $esPiezaUnica = $variante !== null && self::esVariantePiezaUnica($variante, $cantInt);

            $precioCongelado = null;
            if (! $esPiezaUnica) {
                $precioCongelado = isset($preciosCongelados[$varId]) && (float) $preciosCongelados[$varId] > 0
                    ? (float) $preciosCongelados[$varId]
                    : (float) ($variante?->precio ?? $variante?->producto?->precio ?? 0.0);
                $preciosCongelados[$varId] = $precioCongelado;
            } else {
                unset($preciosCongelados[$varId]);
            }

            $atributosItem = [
                'carrito_id' => $carritoBd->id,
                'variante_sku_id' => $varId,
                'cantidad' => $cantInt,
            ];

            if ($tieneColumnaPrecioCongelado) {
                $atributosItem['precio_unitario_congelado'] = $precioCongelado;
            }

            CarritoItem::on('mysql')->create($atributosItem);
        }

        session(['carrito_precios_congelados' => $preciosCongelados]);
    }

    /**
     * Vincula el carrito en sesiÃ³n y sus reservas activas al perfil de Cliente
     * y su carrito en base de datos al momento de iniciar sesiÃ³n o registrarse.
     */
    public static function sincronizarCarritoTrasLogin(Usuario $user): void
    {
        if (! $user->esCliente() || ! Schema::hasTable('clientes') || ! Schema::hasTable('carritos')) {
            return;
        }

        $cliente = Cliente::where('usuario_id', $user->id)->first();
        if (! $cliente) {
            $cliente = Cliente::create([
                'usuario_id' => $user->id,
                'nombre' => $user->nombre,
                'apellidos' => 'Coleccionista',
                'email' => $user->email,
            ]);
        }

        $carritoBd = Carrito::on('mysql')->firstOrCreate(['cliente_id' => $cliente->id]);

        /** @var array<int, int> $carritoSesion */
        $carritoSesion = session('carrito_archivum', []);
        /** @var array<int, float> $preciosCongelados */
        $preciosCongelados = (array) session('carrito_precios_congelados', []);
        $tieneColumnaPrecioCongelado = Schema::hasTable('carrito_items')
            && Schema::hasColumn('carrito_items', 'precio_unitario_congelado');

        /** @var list<int> $idsReservasSesion */
        $idsReservasSesion = array_values(array_map('intval', (array) session('carrito_reservas_ids', [])));

        // 1. Si hay reservas activas en la sesiÃ³n del invitado, asociarlas al carrito_id en BD
        if (! empty($idsReservasSesion) && Schema::hasTable('reservas_stock')) {
            ReservaStock::whereIn('id', $idsReservasSesion)
                ->where('estado', 'activa')
                ->whereNull('carrito_id')
                ->update(['carrito_id' => $carritoBd->id]);
        }

        // 2. Si la sesiÃ³n tiene artÃ­culos, persistirlos en `carrito_items`
        if (! empty($carritoSesion) && Schema::hasTable('carrito_items')) {
            CarritoItem::on('mysql')->where('carrito_id', $carritoBd->id)->delete();

            $variantesMap = VarianteSku::with(['producto.coleccionable', 'existencias'])
                ->whereIn('id', array_map('intval', array_keys($carritoSesion)))
                ->get()
                ->keyBy('id');

            foreach ($carritoSesion as $varianteSkuId => $cantidad) {
                $varId = (int) $varianteSkuId;
                $cantInt = (int) $cantidad;
                /** @var VarianteSku|null $variante */
                $variante = $variantesMap->get($varId);
                $esPiezaUnica = $variante !== null && self::esVariantePiezaUnica($variante, $cantInt);

                $precioCongelado = null;
                if (! $esPiezaUnica) {
                    $precioCongelado = isset($preciosCongelados[$varId]) && (float) $preciosCongelados[$varId] > 0
                        ? (float) $preciosCongelados[$varId]
                        : (float) ($variante?->precio ?? $variante?->producto?->precio ?? 0.0);
                    $preciosCongelados[$varId] = $precioCongelado;
                }

                $atributosItem = [
                    'carrito_id' => $carritoBd->id,
                    'variante_sku_id' => $varId,
                    'cantidad' => $cantInt,
                ];

                if ($tieneColumnaPrecioCongelado) {
                    $atributosItem['precio_unitario_congelado'] = $precioCongelado;
                }

                CarritoItem::on('mysql')->create($atributosItem);
            }
            session(['carrito_precios_congelados' => $preciosCongelados]);
        } elseif (empty($carritoSesion) && Schema::hasTable('carrito_items')) {
            // Si la sesiÃ³n no tenÃ­a nada pero la BD sÃ­, cargar desde la BD a la sesiÃ³n (incluyendo precios congelados)
            $itemsBd = CarritoItem::on('mysql')->where('carrito_id', $carritoBd->id)->get();
            if ($itemsBd->isNotEmpty()) {
                $nuevoMapa = [];
                foreach ($itemsBd as $itemBd) {
                    $varId = (int) $itemBd->variante_sku_id;
                    $nuevoMapa[$varId] = (int) $itemBd->cantidad;
                    if ($itemBd->precio_unitario_congelado !== null) {
                        $preciosCongelados[$varId] = (float) $itemBd->precio_unitario_congelado;
                    }
                }
                session([
                    'carrito_archivum' => $nuevoMapa,
                    'carrito_precios_congelados' => $preciosCongelados,
                ]);
            }
        }
    }
}
