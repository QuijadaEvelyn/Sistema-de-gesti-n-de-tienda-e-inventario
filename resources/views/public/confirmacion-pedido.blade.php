<x-layouts.public :title="'ARCHIVUM · Confirmación y Rastreo de Pedido ' . $pedido->folio">

    @php
        $estadoActualEnvio = $envio?->estado_actual ?? 'en_preparacion';
        $pasoActual = $etapasRastreo[$estadoActualEnvio]['paso'] ?? 1;
        $detalleTarjeta = $pago?->detalles?->first();
        $esCancelado = $pedido->estatus === 'cancelado';
        $esEntregado = ! $esCancelado && ($pedido->estatus === 'entregado' || $estadoActualEnvio === 'entregado');
        $puedeCancelarUsuario = auth()->check()
            && $pedido->puedeCancelarse()
            && (
                (int) ($pedido->cliente?->usuario_id) === (int) auth()->id()
                || auth()->user()->esAdmin()
                || auth()->user()->esVentas()
            );
    @endphp

    @if (session('status'))
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-xs font-medium flex items-center gap-2">
            <span class="material-symbols-outlined text-[18px] text-emerald-600 dark:text-emerald-400">check_circle</span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-6 p-4 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-medium flex items-center gap-2">
            <span class="material-symbols-outlined text-[18px] text-rose-600 dark:text-rose-400">error</span>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Modal / Banner Destacado de Confirmación de Pago Exitoso o Pedido Cancelado -->
    <section class="rounded-2xl {{ $esCancelado ? 'bg-gradient-to-r from-rose-950 to-slate-950 border-rose-500/40' : 'bg-gradient-to-r from-emerald-900 to-teal-950 border-emerald-500/40' }} text-white p-6 sm:p-8 mb-8 shadow-lg border">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6">
            <div class="flex items-start gap-4">
                <div class="w-14 h-14 rounded-2xl {{ $esCancelado ? 'bg-rose-500/20 border-rose-400/40' : 'bg-emerald-500/20 border-emerald-400/40' }} border flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined {{ $esCancelado ? 'text-rose-300' : 'text-emerald-300' }} text-[34px]">{{ $esCancelado ? 'cancel' : 'check_circle' }}</span>
                </div>
                <div class="space-y-1">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full {{ $esCancelado ? 'bg-rose-500/30 text-rose-200' : 'bg-emerald-400/20 text-emerald-200' }} text-[11px] font-label-code uppercase tracking-wider">
                        {{ $esCancelado ? 'Pedido Cancelado · Inventario Reintegrado' : 'Transacción Aprobada · Proceso de Pago Seguro ARCHIVUM' }}
                    </span>
                    <h1 id="banner-pedido-titulo" class="text-2xl sm:text-3xl font-bold font-quicksand">
                        @if ($esCancelado)
                            Pedido Cancelado
                        @elseif ($esEntregado)
                            ¡Pedido Entregado en Domicilio!
                        @elseif ($pedido->estatus === 'enviado' || $estadoActualEnvio === 'en_camino')
                            ¡Pago Exitoso! Tu Pedido va En Camino
                        @else
                            ¡Pago Exitoso! Tu Pedido está en Preparación
                        @endif
                    </h1>
                    <p class="text-xs sm:text-sm {{ $esCancelado ? 'text-rose-100/90' : 'text-emerald-100/90' }}">
                        Folio de Pedido: <strong class="font-label-code">{{ $pedido->folio }}</strong>
                        &middot; Guía de Envío: <strong class="font-label-code">{{ $envio?->numero_guia ?? 'GUA-PENDIENTE' }}</strong>
                        @if ($detalleTarjeta)
                            &middot; Tarjeta terminación <strong>&bull;&bull;&bull;&bull; {{ $detalleTarjeta->ultimos_digitos }}</strong> (Aut. {{ $detalleTarjeta->autorizacion }})
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('public.home') }}" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/20 text-xs font-bold uppercase tracking-wider transition">
                    Volver a la Tienda
                </a>
                @auth
                    <a href="{{ route('cliente.pedidos') }}" class="px-4 py-2.5 rounded-xl bg-emerald-400 text-emerald-950 hover:bg-emerald-300 text-xs font-bold uppercase tracking-wider transition">
                        Ver Mis Pedidos
                    </a>
                @endauth
            </div>
        </div>
    </section>

    <!-- Seguimiento Interactivo en Tiempo Real de Paquete -->
    <section class="bg-white dark:bg-[#171024] rounded-2xl border border-purple-200/80 dark:border-purple-800/60 p-6 sm:p-8 shadow-xs mb-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-purple-100 dark:border-purple-800/60 pb-4">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="text-[11px] font-label-code uppercase tracking-wider text-primary font-bold">
                        Seguimiento de Paquete en Tiempo Real
                    </span>
                    <span id="envio-live-badge"
                          class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-label-code font-bold border {{ $esCancelado ? 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' }}">
                        <span id="envio-live-dot"
                              class="w-2 h-2 rounded-full {{ $esCancelado ? 'bg-rose-500' : ($esEntregado ? 'bg-emerald-500' : 'bg-emerald-500 animate-pulse') }}"></span>
                        <span id="envio-live-texto">{{ $esCancelado ? 'Seguimiento detenido · Pedido cancelado' : ($esEntregado ? 'Sincronizado en vivo · Entrega completada' : 'Sincronización en vivo activa · Cada 5s') }}</span>
                    </span>
                </div>
                <h2 class="text-xl font-bold text-on-surface font-quicksand">
                    Estado del Envío: <span id="envio-estado-titulo">{{ $esCancelado ? 'Pedido Cancelado' : ($etapasRastreo[$estadoActualEnvio]['titulo'] ?? 'Preparando Pedido') }}</span>
                </h2>
                <p class="text-xs text-on-surface-variant">
                    Transportista: <span id="envio-paqueteria-texto">{{ $envio?->paqueteria ?? 'Custodia Climatizada ARCHIVUM' }}</span>
                    &middot; Guía: <strong id="envio-guia-codigo" class="font-label-code">{{ $envio?->numero_guia ?? 'GUA-PENDIENTE' }}</strong>
                    &middot; Entrega estimada: <span id="envio-fecha-estimada">{{ $envio?->fecha_estimada_entrega?->format('d/m/Y') ?? now()->addDays(3)->format('d/m/Y') }}</span>
                </p>
                <p id="pedido-json-status-feedback" class="hidden text-[11px] font-label-code text-emerald-700 dark:text-emerald-400 mt-1"></p>
            </div>

            <!-- Controles de Consulta en Vivo y Cancelación -->
            <div class="flex flex-wrap items-center gap-2">
                @auth
                    <button
                        type="button"
                        id="btn-sincronizar-pedido-json"
                        data-endpoint="{{ route('api.pedidos.seguimiento-json', $pedido) }}"
                        class="px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-700 bg-purple-50 hover:bg-purple-100 dark:bg-purple-950/40 dark:hover:bg-purple-900/60 text-primary dark:text-purple-200 text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 shadow-2xs transition cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[16px]">sync</span>
                        <span id="btn-sincronizar-pedido-texto">Actualizar Estado</span>
                    </button>
                @endauth

                <span id="badge-pedido-cancelado"
                      class="{{ $esCancelado ? 'inline-flex' : 'hidden' }} items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-300 dark:border-rose-700 text-xs font-bold uppercase tracking-wider">
                    <span class="material-symbols-outlined text-[16px]">cancel</span>
                    <span>Pedido Cancelado</span>
                </span>

                @if (! $esCancelado && $puedeCancelarUsuario)
                    <form id="contenedor-cancelar-pedido"
                          method="POST"
                          action="{{ route('pedidos.cancelar', $pedido) }}"
                          data-confirm="¿Estás seguro de que deseas cancelar el pedido {{ $pedido->folio }}? Esta acción liberará los artículos reservados." data-confirm-title="Confirmar acción">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                                id="btn-cancelar-pedido"
                                class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 shadow-xs transition cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">cancel</span>
                            <span>Cancelar Pedido</span>
                        </button>
                    </form>
                @endif

                <span id="badge-entrega-completada"
                      class="{{ $esEntregado ? 'inline-flex' : 'hidden' }} items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-bold">
                    <span class="material-symbols-outlined text-[16px]">verified</span>
                    <span>Entrega Completada</span>
                </span>
            </div>
        </div>

        <!-- Línea de Tiempo de las 4 Etapas Curatoriales -->
        <div id="grid-etapas-rastreo" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            @foreach ($etapasRastreo as $claveEtapa => $infoEtapa)
                @php
                    $completada = ! $esCancelado && ($infoEtapa['paso'] <= $pasoActual);
                    $esActual = ! $esCancelado && ($claveEtapa === $estadoActualEnvio);
                @endphp
                <div data-etapa-card="{{ $claveEtapa }}"
                     data-etapa-paso="{{ $infoEtapa['paso'] }}"
                     class="p-4 rounded-xl border transition-all duration-300 {{ $esActual ? 'border-primary bg-purple-50/70 dark:bg-purple-950/30 shadow-xs' : ($completada ? 'border-emerald-300 dark:border-emerald-800 bg-emerald-50/40 dark:bg-emerald-950/20' : 'border-purple-100 dark:border-purple-900/40 bg-surface-container-low/40 opacity-70') }}">
                    <div class="flex items-center justify-between mb-2">
                        <span data-etapa-icon
                              class="w-9 h-9 rounded-xl flex items-center justify-center transition-colors {{ $completada ? 'bg-primary-container text-white' : 'bg-surface-container text-outline' }}">
                            <span class="material-symbols-outlined text-[20px]">{{ $infoEtapa['icono'] }}</span>
                        </span>
                        <span data-etapa-badge
                              class="text-[10px] font-label-code uppercase px-2 py-0.5 rounded-full transition-colors {{ $esActual ? 'bg-primary text-white font-bold' : ($completada ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-800 dark:text-emerald-200' : 'bg-surface-container text-outline') }}">
                            Paso {{ $infoEtapa['paso'] }} de 4
                        </span>
                    </div>
                    <h3 class="font-bold text-sm text-on-surface font-quicksand">{{ $infoEtapa['titulo'] }}</h3>
                    <p class="text-[11px] font-label-code text-secondary mt-0.5">{{ $infoEtapa['ubicacion'] }}</p>
                    <p class="text-xs text-on-surface-variant mt-2 leading-relaxed">{{ $infoEtapa['descripcion'] }}</p>

                    <form data-etapa-jump-form
                          method="POST"
                          action="{{ route('checkout.simular-envio', $pedido) }}"
                          class="mt-3 {{ ($esCancelado || $esEntregado) ? 'hidden' : '' }}">
                        @csrf
                        <input type="hidden" name="etapa" value="{{ $claveEtapa }}" />
                        <button type="submit"
                                data-etapa-jump-btn
                                class="text-[11px] font-semibold text-primary/80 hover:text-primary hover:underline cursor-pointer">
                            {{ $esActual ? 'Etapa actual' : ($completada ? 'Etapa completada' : 'Saltar a esta etapa →') }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="pt-4">
            <x-tienda.mapa-ruta-envio
                mapId="mapa-confirmacion"
                :origenNombre="'Sucursal Central Bellas Artes'"
                :destinoNombre="'Destino del Pedido #' . $pedido->id . ' (' . ($pedido->direccion?->codigo_postal ? 'CP ' . $pedido->direccion->codigo_postal : 'CDMX') . ')'"
            />
        </div>

        <!-- Bitácora Cronológica de Hitos del Envío -->
        <div id="bitacora-custodia-section"
             class="{{ ($envio && $envio->historial->isNotEmpty()) ? '' : 'hidden' }} pt-4 border-t border-purple-100 dark:border-purple-800/60 space-y-3">
            <h3 class="text-xs font-label-code uppercase tracking-wider text-outline font-bold">
                Bitácora Cronológica de Custodia (<span id="bitacora-custodia-contador">{{ $envio?->historial?->count() ?? 0 }}</span> eventos)
            </h3>
            <div id="bitacora-custodia-lista" class="space-y-2">
                @if ($envio && $envio->historial->isNotEmpty())
                    @foreach ($envio->historial as $hito)
                        <div class="p-3 rounded-xl bg-surface-container-low border border-purple-100 dark:border-purple-800/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                            <div>
                                <span class="font-bold text-on-surface">{{ $hito->descripcion }}</span>
                                <span class="text-on-surface-variant block sm:inline sm:ml-2">&middot; {{ $hito->ubicacion }}</span>
                            </div>
                            <span class="font-label-code text-outline shrink-0">{{ $hito->created_at?->format('d/m/Y H:i:s') }}</span>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>

        <!-- Respaldo discreto de avance manual para pruebas o contingencia -->
        <details id="contenedor-simulacion-manual"
                 class="{{ ($esCancelado || $esEntregado) ? 'hidden' : '' }} pt-2 border-t border-dashed border-purple-100/80 dark:border-purple-800/40 text-xs text-outline">
            <summary class="cursor-pointer select-none hover:text-primary transition inline-flex items-center gap-1.5 text-[11px] font-label-code">
                <span class="material-symbols-outlined text-[14px]">tune</span>
                <span>Respaldo de control manual (modo demostración)</span>
            </summary>
            <div class="mt-2.5 flex items-center justify-between gap-3 flex-wrap">
                <span class="text-[11px] text-on-surface-variant">
                    El envío avanza automáticamente en tiempo real; puedes usar este control únicamente si deseas adelantar una etapa de forma manual.
                </span>
                <form method="POST" action="{{ route('checkout.simular-envio', $pedido) }}">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-lg border border-purple-200 dark:border-purple-700 bg-surface-container-low hover:bg-purple-50 dark:hover:bg-purple-950/40 text-on-surface-variant hover:text-primary text-[11px] font-semibold flex items-center gap-1 transition cursor-pointer">
                        <span class="material-symbols-outlined text-[14px]">fast_forward</span>
                        <span>Simular Siguiente Etapa de Envío</span>
                    </button>
                </form>
            </div>
        </details>
    </section>

    <!-- Detalle de Piezas Adquiridas -->
    <section class="bg-white rounded-2xl border border-purple-200/80 p-6 sm:p-8 shadow-xs space-y-4">
        <h2 class="text-lg font-bold text-on-surface font-quicksand border-b border-purple-100 pb-3">
            Piezas Incluidas en el Pedido {{ $pedido->folio }}
        </h2>
        <div class="divide-y divide-purple-100 text-sm">
            @foreach ($pedido->detalles as $detalle)
                <div class="py-3 flex items-center justify-between">
                    <div>
                        <span class="font-label-code text-xs text-primary font-bold">SKU: #{{ $detalle->varianteSku?->sku }}</span>
                        <h3 class="font-bold text-on-surface">{{ $detalle->varianteSku?->producto?->nombre ?? 'Pieza Catalogada' }}</h3>
                        <p class="text-xs text-on-surface-variant">Cantidad: {{ $detalle->cantidad }} &middot; Precio unitario: ${{ number_format((float) $detalle->precio_unitario, 2) }} MXN</p>
                    </div>
                    <span class="font-tabular-data font-bold text-base text-on-surface">${{ number_format((float) $detalle->subtotal, 2) }} MXN</span>
                </div>
            @endforeach
        </div>
        <div class="pt-3 border-t border-purple-200 flex items-center justify-between text-base font-bold">
            <span>Total Pagado:</span>
            <span class="font-tabular-data text-primary">${{ number_format((float) $pedido->total, 2) }} MXN</span>
        </div>
    </section>

    <!-- Sección de Garantía de Autenticidad y Solicitud de Devolución por Defectos -->
    @php
        $catalogoMotivos = $motivosDevolucion ?? \App\Models\Devolucion::MOTIVOS_CATALOGO;
    @endphp
    <section class="bg-white rounded-2xl border border-purple-200/80 p-6 sm:p-8 shadow-xs mt-8 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-purple-100 pb-4">
            <div>
                <span class="text-[11px] font-label-code uppercase tracking-wider text-primary font-bold">
                    Garantía Curatorial ARCHIVUM
                </span>
                <h2 class="text-lg font-bold text-on-surface font-quicksand">
                    Solicitud de Devolución o Garantía por Defectos
                </h2>
                <p class="text-xs text-on-surface-variant">
                    Si tu pieza llegó en mal estado, presenta daños de traslado o no coincide con la graduación certificada, registra aquí tu solicitud adjuntando evidencia fotográfica.
                </p>
            </div>
        </div>

        @if ($pedido->devoluciones && $pedido->devoluciones->isNotEmpty())
            <div class="space-y-3">
                <h3 class="text-xs font-label-code uppercase tracking-wider text-secondary font-bold">
                    Estado de tus Solicitudes de Devolución ({{ $pedido->devoluciones->count() }})
                </h3>
                @foreach ($pedido->devoluciones as $dev)
                    @php
                        $etapaDev = $dev->estadoOperativo();
                        $badgeDev = match ($etapaDev) {
                            'aprobada' => 'bg-blue-100 text-blue-800 border-blue-300',
                            'producto_retornado' => 'bg-indigo-100 text-indigo-800 border-indigo-300',
                            'reembolso_procesado' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                            'rechazada' => 'bg-rose-100 text-rose-800 border-rose-300',
                            default => 'bg-amber-100 text-amber-800 border-amber-300',
                        };
                    @endphp
                    <div class="p-4 rounded-xl bg-purple-50/50 border border-purple-200/70 space-y-2 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-label-code font-bold text-primary">{{ $dev->folio_devolucion ?? ('#DEV-'.$dev->id) }}</span>
                                <span class="font-bold text-on-surface ml-1">
                                    &middot; {{ $dev->detallePedido?->varianteSku?->producto?->nombre ?? 'Pieza' }} ({{ $dev->cantidad }} u.)
                                </span>
                                <span class="text-outline ml-2">&middot; Reembolso estimado: ${{ number_format((float) $dev->monto_reembolso, 2) }} MXN</span>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-label-code font-bold uppercase {{ $badgeDev }}">
                                {{ $dev->etiquetaEstado() }}
                            </span>
                        </div>
                        <p class="text-on-surface-variant">
                            <strong>Motivo declarado:</strong> {{ $dev->etiquetaMotivo() }}
                            @if ($dev->comentarios_cliente)
                                &mdash; <em>"{{ $dev->comentarios_cliente }}"</em>
                            @endif
                        </p>
                        @php
                            $evidenciasConfirmacion = $dev->obtenerEvidenciasNormalizadas();
                        @endphp
                        @if (! empty($evidenciasConfirmacion))
                            <div class="pt-1 space-y-1.5">
                                <span class="block text-[10px] font-label-code uppercase text-secondary font-bold">
                                    Evidencia Fotográfica Adjunta ({{ count($evidenciasConfirmacion) }})
                                </span>
                                <div class="flex flex-wrap gap-2.5">
                                    @foreach ($evidenciasConfirmacion as $ev)
                                        @php
                                            $urlEvConf = ! empty($ev['ruta']) ? asset('storage/' . $ev['ruta']) : $ev['url'];
                                        @endphp
                                        <a href="{{ $urlEvConf }}" target="_blank" rel="noopener"
                                           class="group relative w-20 h-20 rounded-xl overflow-hidden border border-purple-200 bg-white shadow-2xs block"
                                           title="Ver fotografía de evidencia: {{ $ev['nombre'] }}">
                                            <img src="{{ $urlEvConf }}"
                                                 alt="Evidencia: {{ $ev['nombre'] }}"
                                                 loading="lazy"
                                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200" />
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($dev->guia_retorno)
                            <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900">
                                <div class="font-label-code font-bold">GUÍA DE RETORNO EMITIDA: {{ $dev->guia_retorno }}</div>
                                @if ($dev->instrucciones_retorno)
                                    <p class="mt-0.5 text-[11px]">{{ $dev->instrucciones_retorno }}</p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if (in_array($pedido->estatus, ['pagado', 'enviado', 'entregado'], true))
            <form method="POST"
                  action="{{ route('cliente.devoluciones.store', $pedido) }}"
                  enctype="multipart/form-data"
                  class="space-y-4 text-xs pt-2">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-label-code uppercase text-secondary font-bold mb-1">Pieza Afectada *</label>
                        <select name="detalle_pedido_id" required class="w-full px-3 py-2 rounded-xl border border-purple-200 bg-white text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">
                            @foreach ($pedido->detalles as $detalle)
                                <option value="{{ $detalle->id }}">
                                    {{ $detalle->varianteSku?->sku }} — {{ $detalle->varianteSku?->producto?->nombre ?? 'Pieza' }} ({{ $detalle->cantidad }} u.)
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-label-code uppercase text-secondary font-bold mb-1">Motivo de la Devolución *</label>
                        <select name="motivo" required class="w-full px-3 py-2 rounded-xl border border-purple-200 bg-white text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">
                            @foreach ($catalogoMotivos as $codigoMotivo => $etiquetaMotivo)
                                <option value="{{ $codigoMotivo }}">{{ $etiquetaMotivo }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-label-code uppercase text-secondary font-bold mb-1">Cantidad *</label>
                        <input type="number" name="cantidad" min="1" max="10" value="1" required
                               class="w-full px-3 py-2 rounded-xl border border-purple-200 bg-white text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-label-code uppercase text-secondary font-bold mb-1">
                            Fotografías de Evidencia (JPG, PNG, WEBP)
                        </label>
                        <input type="file" name="evidencias[]" multiple accept="image/*"
                               class="w-full px-3 py-2 rounded-xl border border-purple-200 bg-surface-container-low text-on-surface file:mr-3 file:px-3 file:py-1 file:rounded-lg file:border-0 file:bg-primary-container file:text-white file:text-xs file:font-semibold" />
                    </div>

                    <div>
                        <label class="block font-label-code uppercase text-secondary font-bold mb-1">
                            Comentarios Explicativos *
                        </label>
                        <textarea name="comentarios_cliente" rows="2" required
                                  placeholder="Detalla el daño físico o la discrepancia con la descripción curatorial..."
                                  class="w-full px-3 py-2 rounded-xl border border-purple-200 bg-white text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30"></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-primary-container hover:bg-primary text-white text-xs font-bold uppercase tracking-wider transition cursor-pointer">
                        Solicitar Devolución por Garantía
                    </button>
                </div>
            </form>
        @endif
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const syncBtn = document.getElementById('btn-sincronizar-pedido-json');
            const syncText = document.getElementById('btn-sincronizar-pedido-texto');
            const feedback = document.getElementById('pedido-json-status-feedback');

            if (!syncBtn) return;

            const endpoint = syncBtn.getAttribute('data-endpoint');
            if (!endpoint) return;

            let isSyncing = false;
            let pollingIntervalId = null;
            let esFinalizadoInicial = @json($esCancelado || $esEntregado);

            function detenerPolling() {
                if (pollingIntervalId !== null) {
                    clearInterval(pollingIntervalId);
                    pollingIntervalId = null;
                }
            }

            function actualizarIndicadorVivo(esCancelado, esEntregado, consultadoEn) {
                const badgeEl = document.getElementById('envio-live-badge');
                const dotEl = document.getElementById('envio-live-dot');
                const textoEl = document.getElementById('envio-live-texto');

                if (!badgeEl || !dotEl || !textoEl) return;

                if (esCancelado) {
                    badgeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-label-code font-bold border bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800';
                    dotEl.className = 'w-2 h-2 rounded-full bg-rose-500';
                    textoEl.textContent = 'Seguimiento detenido · Pedido cancelado';
                } else if (esEntregado) {
                    badgeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-label-code font-bold border bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
                    dotEl.className = 'w-2 h-2 rounded-full bg-emerald-500';
                    textoEl.textContent = `Sincronizado en vivo (${consultadoEn || 'OK'}) · Entrega completada`;
                } else {
                    badgeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-label-code font-bold border bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
                    dotEl.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-pulse';
                    textoEl.textContent = `Sincronización en vivo activa · Última consulta ${consultadoEn || 'ahora'}`;
                }
            }

            function actualizarTarjetasEtapas(estadoActual, pasoActual, esCancelado, esFinalizado) {
                const cards = document.querySelectorAll('[data-etapa-card]');
                cards.forEach(function (card) {
                    const clave = card.getAttribute('data-etapa-card');
                    const paso = Number(card.getAttribute('data-etapa-paso') || 0);
                    const esActual = !esCancelado && clave === estadoActual;
                    const completada = !esCancelado && paso <= pasoActual;

                    const baseCard = 'p-4 rounded-xl border transition-all duration-300 ';
                    if (esActual) {
                        card.className = baseCard + 'border-primary bg-purple-50/70 dark:bg-purple-950/30 shadow-xs';
                    } else if (completada) {
                        card.className = baseCard + 'border-emerald-300 dark:border-emerald-800 bg-emerald-50/40 dark:bg-emerald-950/20';
                    } else {
                        card.className = baseCard + 'border-purple-100 dark:border-purple-900/40 bg-surface-container-low/40 opacity-70';
                    }

                    const iconEl = card.querySelector('[data-etapa-icon]');
                    if (iconEl) {
                        iconEl.className = 'w-9 h-9 rounded-xl flex items-center justify-center transition-colors '
                            + (completada ? 'bg-primary-container text-white' : 'bg-surface-container text-outline');
                    }

                    const badgeEl = card.querySelector('[data-etapa-badge]');
                    if (badgeEl) {
                        const baseBadge = 'text-[10px] font-label-code uppercase px-2 py-0.5 rounded-full transition-colors ';
                        if (esActual) {
                            badgeEl.className = baseBadge + 'bg-primary text-white font-bold';
                        } else if (completada) {
                            badgeEl.className = baseBadge + 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-800 dark:text-emerald-200';
                        } else {
                            badgeEl.className = baseBadge + 'bg-surface-container text-outline';
                        }
                    }

                    const jumpForm = card.querySelector('[data-etapa-jump-form]');
                    const jumpBtn = card.querySelector('[data-etapa-jump-btn]');
                    if (jumpForm) {
                        jumpForm.classList.toggle('hidden', Boolean(esFinalizado));
                    }
                    if (jumpBtn) {
                        jumpBtn.textContent = esActual
                            ? 'Etapa actual'
                            : (completada ? 'Etapa completada' : 'Saltar a esta etapa →');
                    }
                });
            }

            function actualizarBitacoraCustodia(historial) {
                if (!Array.isArray(historial)) return;

                const seccionEl = document.getElementById('bitacora-custodia-section');
                const contadorEl = document.getElementById('bitacora-custodia-contador');
                const listaEl = document.getElementById('bitacora-custodia-lista');

                if (contadorEl) {
                    contadorEl.textContent = String(historial.length);
                }

                if (seccionEl) {
                    seccionEl.classList.toggle('hidden', historial.length === 0);
                }

                if (!listaEl) return;

                listaEl.replaceChildren();
                historial.forEach(function (hito) {
                    const row = document.createElement('div');
                    row.className = 'p-3 rounded-xl bg-surface-container-low border border-purple-100 dark:border-purple-800/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs';

                    const leftDiv = document.createElement('div');
                    const descSpan = document.createElement('span');
                    descSpan.className = 'font-bold text-on-surface';
                    descSpan.textContent = hito.descripcion || '';

                    const ubicSpan = document.createElement('span');
                    ubicSpan.className = 'text-on-surface-variant block sm:inline sm:ml-2';
                    ubicSpan.textContent = hito.ubicacion ? `· ${hito.ubicacion}` : '';

                    leftDiv.appendChild(descSpan);
                    leftDiv.appendChild(ubicSpan);

                    const fechaSpan = document.createElement('span');
                    fechaSpan.className = 'font-label-code text-outline shrink-0';
                    fechaSpan.textContent = hito.fecha || '';

                    row.appendChild(leftDiv);
                    row.appendChild(fechaSpan);
                    listaEl.appendChild(row);
                });
            }

            async function sincronizarSeguimientoPedido(esManual) {
                if (isSyncing) return;
                isSyncing = true;

                if (esManual) {
                    syncBtn.disabled = true;
                    if (syncText) syncText.textContent = 'Consultando...';
                }

                try {
                    const tabToken = sessionStorage.getItem('archivum_tab_token')
                        || sessionStorage.getItem('tab_session_id')
                        || '';

                    const response = await fetch(endpoint, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-Tab-Token': tabToken,
                            'X-Tab-Session-Id': tabToken
                        }
                    });

                    const payload = await response.json();

                    if (!response.ok || payload.status !== 'success') {
                        throw new Error(payload.message || 'No fue posible consultar el estado del pedido.');
                    }

                    const estatusPedido = String(payload.pedido?.estatus || '');
                    const estadoActual = String(payload.envio?.estado_actual || 'en_preparacion');
                    const pasoActual = Number(payload.envio?.paso_actual ?? 1);
                    const puedeCancelarse = Boolean(payload.pedido?.puede_cancelarse);
                    const esCancelado = estatusPedido === 'cancelado';
                    const esEntregado = !esCancelado && (estatusPedido === 'entregado' || estadoActual === 'entregado');
                    const esFinalizado = Boolean(payload.pedido?.es_finalizado) || esCancelado || esEntregado;

                    const tituloEl = document.getElementById('envio-estado-titulo');
                    const bannerTituloEl = document.getElementById('banner-pedido-titulo');
                    const guiaEl = document.getElementById('envio-guia-codigo');
                    const paqEl = document.getElementById('envio-paqueteria-texto');
                    const fechaEl = document.getElementById('envio-fecha-estimada');

                    if (tituloEl && payload.envio?.titulo_etapa) tituloEl.textContent = payload.envio.titulo_etapa;
                    if (guiaEl && payload.envio?.numero_guia) guiaEl.textContent = payload.envio.numero_guia;
                    if (paqEl && payload.envio?.paqueteria) paqEl.textContent = payload.envio.paqueteria;
                    if (fechaEl && payload.envio?.fecha_estimada_entrega) fechaEl.textContent = payload.envio.fecha_estimada_entrega;

                    if (bannerTituloEl) {
                        if (esCancelado) {
                            bannerTituloEl.textContent = 'Pedido Cancelado';
                        } else if (esEntregado) {
                            bannerTituloEl.textContent = '¡Pedido Entregado en Domicilio!';
                        } else if (estadoActual === 'en_camino' || estatusPedido === 'enviado') {
                            bannerTituloEl.textContent = '¡Pago Exitoso! Tu Pedido va En Camino';
                        } else {
                            bannerTituloEl.textContent = '¡Pago Exitoso! Tu Pedido está en Preparación';
                        }
                    }

                    actualizarIndicadorVivo(esCancelado, esEntregado, payload.consultado_en);
                    actualizarTarjetasEtapas(estadoActual, pasoActual, esCancelado, esFinalizado);
                    actualizarBitacoraCustodia(payload.envio?.historial);

                    // Ocultar botón "Cancelar Pedido" en cuanto llegue a Paso 3 (En Camino), Entregado o Cancelado
                    const contenedorCancelarEl = document.getElementById('contenedor-cancelar-pedido');
                    if (contenedorCancelarEl && !puedeCancelarse) {
                        contenedorCancelarEl.classList.add('hidden');
                    }

                    const badgeEntregadoEl = document.getElementById('badge-entrega-completada');
                    if (badgeEntregadoEl) {
                        badgeEntregadoEl.classList.toggle('hidden', !esEntregado);
                        badgeEntregadoEl.classList.toggle('inline-flex', esEntregado);
                    }

                    const badgeCanceladoEl = document.getElementById('badge-pedido-cancelado');
                    if (badgeCanceladoEl) {
                        badgeCanceladoEl.classList.toggle('hidden', !esCancelado);
                        badgeCanceladoEl.classList.toggle('inline-flex', esCancelado);
                    }

                    const contenedorSimulacionEl = document.getElementById('contenedor-simulacion-manual');
                    if (contenedorSimulacionEl && esFinalizado) {
                        contenedorSimulacionEl.classList.add('hidden');
                    }

                    if (feedback) {
                        feedback.textContent = `Sincronizado en vivo (${payload.consultado_en}) · Etapa ${pasoActual || '-'} de 4: ${payload.envio?.titulo_etapa || ''} · Estatus pedido: ${estatusPedido.toUpperCase()} · Eventos: ${payload.envio?.eventos_registrados ?? 0}`;
                        feedback.classList.remove('hidden');
                    }

                    if (esFinalizado) {
                        detenerPolling();
                    }
                } catch (err) {
                    if (feedback && esManual) {
                        feedback.textContent = err.message || 'Error de conexión al sincronizar el pedido.';
                        feedback.classList.remove('hidden');
                    }
                } finally {
                    isSyncing = false;
                    syncBtn.disabled = false;
                    if (syncText) syncText.textContent = 'Actualizar Estado';
                }
            }

            syncBtn.addEventListener('click', function () {
                sincronizarSeguimientoPedido(true);
            });

            if (!esFinalizadoInicial) {
                pollingIntervalId = setInterval(function () {
                    sincronizarSeguimientoPedido(false);
                }, 5000);
            }
        });
    </script>

</x-layouts.public>

