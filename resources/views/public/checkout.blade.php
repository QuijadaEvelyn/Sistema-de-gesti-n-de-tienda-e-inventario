<x-layouts.public title="ARCHIVUM · Proceso de Pago Seguro">

    @if (empty($carrito['items']))
        <!-- Vista de Carrito / Checkout Vacía con Centrado Vertical Completo -->
        <div class="min-h-[70vh] flex flex-col justify-center items-center py-6">
            <div class="w-full max-w-xl bg-white rounded-3xl border border-purple-200/80 p-8 sm:p-12 text-center shadow-lg space-y-5 my-auto">
                <div class="w-20 h-20 rounded-3xl bg-surface-container mx-auto flex items-center justify-center text-outline shadow-2xs border border-purple-200/60">
                    <span class="material-symbols-outlined text-[42px] text-primary">shopping_bag</span>
                </div>
                
                <div class="space-y-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary/10 text-primary text-xs font-label-code uppercase tracking-wider">
                        <span class="material-symbols-outlined text-[14px]">shopping_bag</span>
                        <span>Carrito de Compras</span>
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-bold text-on-surface font-quicksand">Tu Carrito de Compras está vacío</h1>
                    <p class="text-sm text-on-surface-variant max-w-md mx-auto leading-relaxed">
                        Explora nuestras secciones de Libros, Discos o Coleccionables y agrega productos a tu carrito para continuar con tu compra.
                    </p>
                </div>

                <div class="flex flex-wrap justify-center gap-3 pt-2">
                    <a href="{{ route('public.libros') }}" class="btn-glass-purple px-5 py-2.5 rounded-xl text-xs font-label-md font-bold uppercase tracking-wider flex items-center gap-1.5 shadow-md">
                        <span class="material-symbols-outlined text-[16px]">auto_stories</span>
                        <span>Ver Libros Raros</span>
                    </a>
                    <a href="{{ route('public.vinilos') }}" class="btn-glass-surface px-5 py-2.5 rounded-xl text-xs font-label-md font-bold uppercase tracking-wider flex items-center gap-1.5 shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">album</span>
                        <span>Ver Vinilos Históricos</span>
                    </a>
                    <a href="{{ route('public.memorabilia') }}" class="btn-glass-surface px-5 py-2.5 rounded-xl text-xs font-label-md font-bold uppercase tracking-wider flex items-center gap-1.5 shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">history_edu</span>
                        <span>Ver Memorabilia</span>
                    </a>
                </div>

                <div class="pt-4 border-t border-purple-100 flex items-center justify-center">
                    <a href="{{ route('public.home') }}" class="text-xs font-label-md text-primary hover:underline inline-flex items-center gap-1 font-semibold">
                        <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                        <span>Volver al Catálogo General</span>
                    </a>
                </div>
            </div>
        </div>
    @else
        <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-purple-200/80 pb-5">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary/10 text-primary text-xs font-label-code uppercase tracking-wider">
                        <span class="material-symbols-outlined text-[14px]">verified_user</span>
                        <span>Proceso de Pago Seguro Activo</span>
                    </span>
                    @if (! empty($carrito['tiene_piezas_unicas']))
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 border border-amber-300 text-amber-900 text-xs font-label-code font-bold uppercase tracking-wider">
                            <span class="material-symbols-outlined text-[14px] text-amber-700 animate-pulse">timer</span>
                            <span>Reserva Piezas Únicas Expira en:</span>
                            <span id="checkout-reservation-timer" class="font-tabular-data">{{ $carrito['tiempo_formateado'] ?? '05:00 min' }}</span>
                        </span>
                    @endif
                    @if (! empty($carrito['tiene_productos_regulares']))
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-label-code font-bold uppercase tracking-wider">
                            <span class="material-symbols-outlined text-[14px] text-emerald-600">event_available</span>
                            <span>Productos Regulares: Guardado por 7 días</span>
                        </span>
                    @endif
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-on-surface font-quicksand">Checkout &amp; Proceso de Pago Seguro</h1>
                <p class="text-xs text-on-surface-variant mt-1">
                    En modo simulación puedes ingresar cualquier número de tarjeta de crédito para completar la compra y probar el rastreo de envío.
                </p>
            </div>
            <a href="{{ route('public.home') }}" class="text-xs font-label-md text-primary hover:underline flex items-center gap-1">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                <span>Seguir Explorando el Catálogo</span>
            </a>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

            <!-- Formulario de Entrega y Pasarela de Tarjeta Simulada -->
            <div class="lg:col-span-7">
                <form method="POST" action="{{ route('checkout.pagar') }}" class="bg-white rounded-2xl border border-purple-200/80 p-6 sm:p-8 shadow-xs space-y-6">
                    @csrf

                    @if ($errors->any())
                        <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-900 text-xs space-y-1">
                            @foreach ($errors->all() as $error)
                                <p>&bull; {{ $error }}</p>
                            @endforeach
                        </div>
                    @endif

                    <!-- 1. Datos del Coleccionista y Destino de Custodia -->
                    <div class="space-y-4">
                        <h2 class="text-base font-bold text-on-surface font-quicksand flex items-center gap-2 border-b border-purple-100 pb-2">
                            <span class="material-symbols-outlined text-primary text-[20px]">local_shipping</span>
                            <span>1. Datos del Coleccionista &amp; Dirección de Entrega</span>
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Nombre Completo</label>
                                <input type="text" name="nombre_completo" value="{{ old('nombre_completo', $usuario?->nombre ?? 'Elena Ramírez') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Correo Electrónico</label>
                                <input type="email" name="email" value="{{ old('email', $usuario?->email ?? 'elena.ramirez@gmail.com') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Calle y Número</label>
                                <input type="text" name="calle" value="{{ old('calle', 'Av. Álvaro Obregón 185, Col. Roma Norte') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Teléfono</label>
                                <input type="text" name="telefono" value="{{ old('telefono', '5512345678') }}" class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Ciudad / Alcaldía</label>
                                <input type="text" name="ciudad" value="{{ old('ciudad', 'Cuauhtémoc') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Estado</label>
                                <input type="text" name="estado" value="{{ old('estado', 'Ciudad de México') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Código Postal</label>
                                <input type="text" id="checkout-codigo-postal" name="codigo_postal" maxlength="5" value="{{ old('codigo_postal', '06700') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm font-mono" />
                                <p id="checkout-cp-status" class="text-[11px] text-purple-700 mt-1 font-medium"></p>
                            </div>
                        </div>

                        <input type="hidden" name="tipo_envio" id="input-tipo-envio" value="estandar" />
                        <input type="hidden" name="costo_envio" id="input-costo-envio" value="0" />
                        <input type="hidden" name="lat_destino" id="input-lat-destino" value="19.4194" />
                        <input type="hidden" name="lng_destino" id="input-lng-destino" value="-99.1627" />
                        <input type="hidden" name="distancia_km" id="input-distancia-km" value="4.2" />

                        {{-- Cotizador Dinámico de Paquetería Tipo Amazon --}}
                        <div class="pt-3 space-y-3">
                            <div class="flex items-center justify-between border-b border-purple-100 pb-2">
                                <h3 class="text-sm font-bold text-on-surface font-quicksand flex items-center gap-2">
                                    <span class="material-symbols-outlined text-primary text-[19px]">local_shipping</span>
                                    <span>Elige tu Modalidad de Envío (Cotización en Vivo)</span>
                                </h3>
                                <span id="checkout-distancia-badge" class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-purple-100 text-purple-800">
                                    Calculando ruta...
                                </span>
                            </div>

                            <div id="checkout-opciones-envio" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div class="col-span-full text-xs text-slate-500 py-4 text-center">
                                    Ingresa tu código postal de 5 dígitos para cotizar tarifas en tiempo real...
                                </div>
                            </div>
                        </div>

                        {{-- Vista Previa en Vivo del Mapa de Ruta --}}
                        <div class="pt-2">
                            <x-tienda.mapa-ruta-envio mapId="mapa-checkout" :modoCompacto="true" />
                        </div>
                    </div>

                    <!-- 2. Pasarela de Pago Simulada (Acepta cualquier tarjeta) -->
                    <div class="space-y-4 pt-2">
                        <div class="flex items-center justify-between border-b border-purple-100 pb-2">
                            <h2 class="text-base font-bold text-on-surface font-quicksand flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-[20px]">credit_card</span>
                                <span>2. Pasarela de Pago con Tarjeta (Modo Simulación)</span>
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-label-code uppercase">
                                Acepta cualquier numeración
                            </span>
                        </div>

                        <div class="p-3.5 rounded-xl bg-purple-50/70 border border-purple-200/70 text-xs text-on-surface-variant flex items-center gap-2.5">
                            <span class="material-symbols-outlined text-primary text-[18px]">science</span>
                            <span>
                                <strong>Modo de Prueba Activo:</strong> Ingresa cualquier número de tarjeta de crédito o débito (por ejemplo <code class="font-label-code text-primary">4532 8899 1122 4242</code>) para autorizar la compra instantáneamente.
                            </span>
                        </div>

                        <div>
                            <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Nombre del Titular en la Tarjeta</label>
                            <input type="text" name="nombre_titular" value="{{ old('nombre_titular', $usuario?->nombre ?? 'ELENA RAMIREZ') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm uppercase" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                            <div class="sm:col-span-6">
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Número de Tarjeta (Cualquier número)</label>
                                <input type="text" name="numero_tarjeta" value="{{ old('numero_tarjeta', '4532 8899 1122 4242') }}" required placeholder="XXXX XXXX XXXX XXXX" class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm font-label-code" />
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">Vencimiento</label>
                                <input type="text" name="expiracion" value="{{ old('expiracion', '09/29') }}" required placeholder="MM/AA" class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm font-label-code" />
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-xs font-label-code uppercase text-on-surface mb-1">CVV</label>
                                <input type="text" name="cvv" value="{{ old('cvv', '842') }}" required placeholder="123" class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 text-sm font-label-code" />
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn-glass-purple w-full py-4 px-6 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[20px]">verified</span>
                        <span id="checkout-btn-total">Confirmar y Procesar Pago Simulado (${{ number_format($carrito['total'], 2) }} MXN)</span>
                    </button>
                </form>
            </div>

            <!-- Resumen de Lotes en Custodia con División entre Piezas Únicas (5 min) y Productos Regulares (7 días) -->
            <div class="lg:col-span-5 space-y-4">
                <div class="bg-white rounded-2xl border border-purple-200/80 p-6 shadow-xs space-y-5">
                    <h2 class="text-base font-bold text-on-surface font-quicksand border-b border-purple-100 pb-3">
                        Resumen de Lotes a Adquirir ({{ $carrito['cantidad_total'] }})
                    </h2>

                    @if (! empty($carrito['tiene_piezas_unicas']))
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-500/30">
                                <span class="text-[11px] font-label-code font-bold uppercase text-primary flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[15px]">diamond</span>
                                    <span>Piezas Únicas (Reserva de 5 min)</span>
                                </span>
                                <span class="text-[11px] font-tabular-data font-bold text-primary unique-timer-readout">{{ $carrito['tiempo_formateado'] ?? '05:00 min' }}</span>
                            </div>

                            <div class="divide-y divide-purple-100">
                                @foreach ($carrito['items_piezas_unicas'] as $item)
                                    <div class="py-3 flex items-start justify-between gap-3">
                                        <div>
                                            <span class="text-[10px] font-label-code text-primary font-bold">SKU: #{{ $item['sku'] }} &middot; PIEZA ÚNICA 1/1</span>
                                            <h3 class="text-sm font-bold text-on-surface font-quicksand">{{ $item['nombre'] }}</h3>
                                            <p class="text-xs text-on-surface-variant">{{ $item['subtitulo'] }} &middot; Cantidad: {{ $item['cantidad'] }}</p>
                                        </div>
                                        <div class="text-right">
                                            <span class="font-tabular-data font-bold text-sm text-on-surface">${{ number_format($item['subtotal'], 2) }}</span>
                                            <form method="POST" action="{{ route('carrito.remover', $item['variante_sku_id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[11px] text-error hover:underline">Quitar</button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if (! empty($carrito['tiene_ambos_tipos']))
                        <div class="border-t-2 border-dashed border-purple-200"></div>
                    @endif

                    @if (! empty($carrito['tiene_productos_regulares']))
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-emerald-50/80 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-500/30">
                                <span class="text-[11px] font-label-code font-bold uppercase text-emerald-800 dark:text-emerald-300 flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[15px]">inventory_2</span>
                                    <span>Productos Regulares (Vigencia de 7 días)</span>
                                </span>
                                <span class="text-[10px] font-label-code font-bold uppercase text-emerald-700 dark:text-emerald-300">Guardado por 7 días</span>
                            </div>

                            <div class="divide-y divide-purple-100">
                                @foreach ($carrito['items_regulares'] as $item)
                                    <div class="py-3 flex items-start justify-between gap-3">
                                        <div>
                                            <span class="text-[10px] font-label-code text-primary font-bold">SKU: #{{ $item['sku'] }} &middot; GUARDADO POR 7 DÍAS</span>
                                            <h3 class="text-sm font-bold text-on-surface font-quicksand">{{ $item['nombre'] }}</h3>
                                            <p class="text-xs text-on-surface-variant">
                                                {{ $item['subtitulo'] }} &middot; Cantidad: {{ $item['cantidad'] }} &middot; ${{ number_format($item['precio'], 2) }} MXN c/u (Precio congelado)
                                                @if (! empty($item['cambio_precio_catalogo']))
                                                    <span class="line-through text-outline ml-1">${{ number_format($item['precio_catalogo_actual'], 2) }} MXN</span>
                                                @endif
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <span class="font-tabular-data font-bold text-sm text-on-surface">${{ number_format($item['subtotal'], 2) }}</span>
                                            <form method="POST" action="{{ route('carrito.remover', $item['variante_sku_id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[11px] text-error hover:underline">Quitar</button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="pt-3 border-t border-purple-200/70 space-y-2 text-xs">
                        @if (! empty($carrito['tiene_ambos_tipos']))
                            <div class="flex justify-between text-on-surface-variant">
                                <span>Subtotal Piezas Únicas (5 min):</span>
                                <span class="font-tabular-data">${{ number_format($carrito['subtotal_piezas_unicas'], 2) }} MXN</span>
                            </div>
                            <div class="flex justify-between text-on-surface-variant">
                                <span>Subtotal Productos Regulares (7 días):</span>
                                <span class="font-tabular-data">${{ number_format($carrito['subtotal_regulares'], 2) }} MXN</span>
                            </div>
                        @endif
                        <div class="flex justify-between text-on-surface-variant">
                            <span>Subtotal:</span>
                            <span id="checkout-subtotal" class="font-tabular-data">${{ number_format($carrito['subtotal'], 2) }} MXN</span>
                        </div>
                        <div class="flex justify-between text-on-surface-variant">
                            <span>Envío Seguro &amp; Empaque Protegido:</span>
                            <span id="checkout-costo-envio" class="text-purple-700 font-semibold font-tabular-data">$0.00 MXN</span>
                        </div>
                        <div class="flex justify-between text-base font-bold text-on-surface pt-2 border-t border-purple-100">
                            <span>Total a Pagar:</span>
                            <span id="checkout-total" class="font-tabular-data text-primary">${{ number_format($carrito['total'], 2) }} MXN</span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <script>
        (function () {
            const subtotalBase = @json((float) ($carrito['total'] ?? 0));
            const endpointCotizar = @json(route('api.envios.cotizar'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

            const inputCp = document.getElementById('checkout-codigo-postal');
            const statusCp = document.getElementById('checkout-cp-status');
            const badgeDist = document.getElementById('checkout-distancia-badge');
            const contOpciones = document.getElementById('checkout-opciones-envio');

            const elCostoEnvio = document.getElementById('checkout-costo-envio');
            const elTotal = document.getElementById('checkout-total');
            const elBtnTotal = document.getElementById('checkout-btn-total');

            const hidTipo = document.getElementById('input-tipo-envio');
            const hidCosto = document.getElementById('input-costo-envio');
            const hidLat = document.getElementById('input-lat-destino');
            const hidLng = document.getElementById('input-lng-destino');
            const hidDist = document.getElementById('input-distancia-km');

            let opcionesActuales = [];
            let opcionSeleccionada = 'estandar';

            function formatoMXN(n) {
                return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' MXN';
            }

            function aplicarOpcion(codigo) {
                const op = opcionesActuales.find((o) => o.codigo === codigo) || opcionesActuales[0];
                if (!op) return;
                opcionSeleccionada = op.codigo;

                const totalFinal = subtotalBase + Number(op.precio);
                if (elCostoEnvio) elCostoEnvio.textContent = formatoMXN(op.precio);
                if (elTotal) elTotal.textContent = formatoMXN(totalFinal);
                if (elBtnTotal) elBtnTotal.textContent = `Confirmar y Procesar Pago Simulado (${formatoMXN(totalFinal)})`;
                if (hidTipo) hidTipo.value = op.codigo;
                if (hidCosto) hidCosto.value = op.precio;

                contOpciones?.querySelectorAll('[data-envio-card]').forEach((card) => {
                    const activo = card.dataset.envioCard === op.codigo;
                    card.className = activo
                        ? 'p-3.5 rounded-2xl border-2 border-purple-600 bg-purple-50/80 shadow-sm cursor-pointer transition text-left flex flex-col justify-between gap-2'
                        : 'p-3.5 rounded-2xl border border-purple-200/80 bg-white hover:border-purple-400 cursor-pointer transition text-left flex flex-col justify-between gap-2';
                });
            }

            function renderizarOpciones(opciones) {
                if (!contOpciones) return;
                opcionesActuales = opciones;
                contOpciones.innerHTML = opciones.map((op) => `
                    <button type="button" data-envio-card="${op.codigo}" class="p-3.5 rounded-2xl border border-purple-200/80 bg-white hover:border-purple-400 cursor-pointer transition text-left flex flex-col justify-between gap-2">
                        <div>
                            <div class="flex items-center justify-between gap-1 mb-1">
                                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-purple-100 text-purple-800">${op.badge}</span>
                                <span class="text-sm font-extrabold text-purple-900">${formatoMXN(op.precio)}</span>
                            </div>
                            <p class="text-xs font-bold text-slate-900">${op.nombre}</p>
                            <p class="text-[11px] font-semibold text-emerald-700 mt-0.5">${op.plazo} · Est. ${op.fecha_estimada}</p>
                            <p class="text-[10px] text-slate-500 mt-1 leading-snug">${op.descripcion}</p>
                        </div>
                    </button>
                `).join('');

                contOpciones.querySelectorAll('[data-envio-card]').forEach((card) => {
                    card.addEventListener('click', () => aplicarOpcion(card.dataset.envioCard));
                });

                aplicarOpcion(opcionSeleccionada);
            }

            async function cotizarCp(cp) {
                if (!/^\d{5}$/.test(cp)) {
                    if (statusCp) statusCp.textContent = 'Ingresa 5 dígitos para cotizar el envío.';
                    return;
                }
                if (statusCp) statusCp.textContent = 'Geocodificando CP y calculando ruta...';
                try {
                    const res = await fetch(endpointCotizar, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ codigo_postal: cp }),
                    });
                    if (!res.ok) throw new Error('Error al cotizar');
                    const data = await res.json();

                    if (statusCp) statusCp.textContent = `Destino detectado: ${data.destino.display_name}`;
                    if (badgeDist) badgeDist.textContent = `${data.distancia_km} km · ${data.tiempo_estimado}`;
                    if (hidLat) hidLat.value = data.destino.lat;
                    if (hidLng) hidLng.value = data.destino.lng;
                    if (hidDist) hidDist.value = data.distancia_km;

                    renderizarOpciones(data.opciones || []);

                    if (window.archivumMapaRuta_mapa_checkout) {
                        window.archivumMapaRuta_mapa_checkout.actualizarRuta(data);
                    }
                } catch (_) {
                    if (statusCp) statusCp.textContent = 'No se pudo cotizar en este momento. Intenta de nuevo.';
                }
            }

            let debounce = null;
            inputCp?.addEventListener('input', () => {
                const cp = (inputCp.value || '').replace(/\D/g, '').slice(0, 5);
                inputCp.value = cp;
                clearTimeout(debounce);
                if (cp.length === 5) {
                    debounce = setTimeout(() => cotizarCp(cp), 250);
                }
            });

            if (inputCp && /^\d{5}$/.test(inputCp.value.trim())) {
                cotizarCp(inputCp.value.trim());
            }
        })();
        </script>
    @endif

</x-layouts.public>

