<x-layouts.admin title="ARCHIVUM · Módulo de Reportes & Exportación (CSV / PDF)" active-route="reportes">
    <div class="space-y-6">

        {{-- Encabezado Institucional y Botones de Exportación Directa --}}
        <div class="flex flex-col lg:flex-row lg:items-end justify-between border-b border-purple-200/70 dark:border-purple-500/30 pb-5 gap-4">
            <div>
                <p class="font-label-code text-[10px] uppercase tracking-[0.25em] text-secondary mb-1">ARCHIVUM — Bibliotheca &amp; Discos · Inteligencia Operativa</p>
                <h1 class="text-2xl font-bold text-on-surface font-quicksand">Módulo de Reportes &amp; Exportación (CSV y PDF)</h1>
                <p class="text-xs text-on-surface-variant mt-1">
                    Tablero ejecutivo de KPIs y 5 reportes calculados en tiempo real: ventas, inventario por sede, movimientos, órdenes por proveedor y cancelaciones auditadas.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Botón Exportar Ventas CSV --}}
                <a href="{{ route('admin.reportes.ventas.csv', array_filter(['sucursal_id' => $sucursalSeleccionada, 'fecha_inicio' => $fechaInicio ?? null, 'fecha_fin' => $fechaFin ?? null])) }}"
                   id="btn-exportar-ventas-csv"
                   class="btn-glass-surface px-4 py-2.5 rounded-xl text-emerald-700 dark:text-emerald-300 text-xs font-label-md flex items-center gap-2 shadow-xs">
                    <span class="material-symbols-outlined text-[18px]">point_of_sale</span>
                    <span>Exportar Ventas CSV (.csv)</span>
                </a>

                {{-- Botón Exportar Inventario CSV --}}
                <a href="{{ route('admin.reportes.csv', array_filter(['sucursal_id' => $sucursalSeleccionada, 'tipo_catalogo' => $categoriaSeleccionada])) }}"
                   id="btn-exportar-csv"
                   class="btn-glass-surface px-4 py-2.5 rounded-xl text-primary text-xs font-label-md flex items-center gap-2 shadow-xs">
                    <span class="material-symbols-outlined text-[18px]">table_view</span>
                    <span>Exportar CSV (.csv)</span>
                </a>

                {{-- Botón Vista Previa Imprimible Oficial --}}
                <a href="{{ route('admin.reportes.pdf', array_filter(['sucursal_id' => $sucursalSeleccionada, 'tipo_catalogo' => $categoriaSeleccionada, 'vista_previa' => 1])) }}"
                   target="_blank"
                   class="btn-glass-surface px-4 py-2.5 rounded-xl text-on-surface-variant text-xs font-label-md flex items-center gap-2 shadow-xs">
                    <span class="material-symbols-outlined text-[18px]">print</span>
                    <span>Hoja Oficial</span>
                </a>

                {{-- Botón Exportar PDF Oficial --}}
                <a href="{{ route('admin.reportes.pdf', array_filter(['sucursal_id' => $sucursalSeleccionada, 'tipo_catalogo' => $categoriaSeleccionada])) }}"
                   id="btn-exportar-pdf"
                   class="btn-glass-purple px-5 py-2.5 rounded-xl text-xs font-label-md flex items-center gap-2 shadow-md">
                    <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
                    <span>Descargar PDF Oficial (.pdf)</span>
                </a>
            </div>
        </div>

        {{-- Barra de Filtros Dinámicos por Sucursal, Categoría y Periodo --}}
        <form method="GET" action="{{ route('admin.reportes') }}" class="bg-surface-container-lowest dark:bg-[#1a1329] p-4 rounded-2xl border border-purple-200/70 dark:border-purple-800/40 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 items-end gap-3 shadow-2xs">
            <div>
                <label for="sucursal_id" class="block font-label-code text-[10px] uppercase tracking-widest text-secondary mb-1">Sucursal</label>
                <select id="sucursal_id" name="sucursal_id" class="w-full px-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface">
                    <option value="all" @selected($sucursalSeleccionada === null)>Todas las Sucursales Activas</option>
                    @foreach($sucursales as $sucursal)
                        <option value="{{ $sucursal->id }}" @selected($sucursalSeleccionada === $sucursal->id)>
                            {{ $sucursal->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="tipo_catalogo" class="block font-label-code text-[10px] uppercase tracking-widest text-secondary mb-1">Categoría</label>
                <select id="tipo_catalogo" name="tipo_catalogo" class="w-full px-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface">
                    <option value="">Catálogo Completo</option>
                    <option value="libro" @selected($categoriaSeleccionada === 'libro')>Libros &amp; Ediciones Especiales</option>
                    <option value="disco" @selected($categoriaSeleccionada === 'disco')>Discos &amp; Vinilos</option>
                    <option value="coleccionable" @selected($categoriaSeleccionada === 'coleccionable')>Coleccionables</option>
                </select>
            </div>

            <div>
                <label for="fecha_inicio" class="block font-label-code text-[10px] uppercase tracking-widest text-secondary mb-1">Fecha Inicio</label>
                <input type="date" id="fecha_inicio" name="fecha_inicio" value="{{ $fechaInicio ?? '' }}" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface" />
            </div>

            <div>
                <label for="fecha_fin" class="block font-label-code text-[10px] uppercase tracking-widest text-secondary mb-1">Fecha Fin</label>
                <input type="date" id="fecha_fin" name="fecha_fin" value="{{ $fechaFin ?? '' }}" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface" />
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="btn-glass-purple px-5 py-2 rounded-xl text-xs font-bold uppercase tracking-wider cursor-pointer flex-1">
                    Aplicar Filtro
                </button>
                @if($sucursalSeleccionada !== null || $categoriaSeleccionada !== null || !empty($fechaInicio) || !empty($fechaFin))
                    <a href="{{ route('admin.reportes', ['sucursal_id' => 'all']) }}" class="btn-glass-surface px-4 py-2 rounded-xl text-xs font-label-code uppercase tracking-wider">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>

        {{-- TABLERO RESUMEN EJECUTIVO (KPIs) --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 p-5 shadow-2xs">
                <span class="font-label-code text-[10px] uppercase tracking-widest text-secondary block mb-1.5">Valor Total del Catálogo</span>
                <span class="text-2xl font-bold text-on-surface font-quicksand">
                    ${{ number_format($resumen['valor_total_acervo'], 2) }} <span class="text-xs font-normal text-outline">MXN</span>
                </span>
                <div class="mt-2.5 flex items-center gap-1.5 text-secondary text-xs font-label-code">
                    <span class="material-symbols-outlined text-sm">verified</span>
                    <span>Inventario valorizado activo</span>
                </div>
            </div>

            <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 p-5 shadow-2xs">
                <span class="font-label-code text-[10px] uppercase tracking-widest text-secondary block mb-1.5">Inventario Disponible</span>
                <span class="text-2xl font-bold text-on-surface font-quicksand">
                    {{ number_format($resumen['total_unidades_boveda']) }} <span class="text-xs font-normal text-outline">unidades</span>
                </span>
                <div class="mt-2.5 flex items-center justify-between text-xs font-label-code text-on-surface-variant">
                    <span>{{ $resumen['total_skus'] }} SKUs registrados</span>
                    <span class="text-amber-700 dark:text-amber-300 font-semibold">{{ $resumen['reservas_activas'] }} en carrito</span>
                </div>
            </div>

            <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 p-5 shadow-2xs">
                <span class="font-label-code text-[10px] uppercase tracking-widest text-secondary block mb-1.5">Piezas Únicas &amp; Certificados COA</span>
                <span class="text-2xl font-bold text-on-surface font-quicksand">
                    {{ number_format($rotacionPiezas['total_piezas']) }} <span class="text-xs font-normal text-outline">series</span>
                </span>
                <div class="mt-2.5 flex items-center justify-between text-xs font-label-code text-on-surface-variant">
                    <span>Disponibles: {{ $rotacionPiezas['total_disponibles'] }}</span>
                    <span class="text-primary font-semibold">Rotación: {{ number_format($rotacionPiezas['tasa_rotacion_porcentaje'], 1) }}%</span>
                </div>
            </div>

            <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 p-5 shadow-2xs">
                <span class="font-label-code text-[10px] uppercase tracking-widest text-secondary block mb-1.5">Ventas Netas (Sin Cancelados)</span>
                <span class="text-2xl font-bold text-on-surface font-quicksand">
                    ${{ number_format($reporteVentas['totales']['ingresos_totales'] ?? $resumen['ingresos_acumulados'], 2) }} <span class="text-xs font-normal text-outline">MXN</span>
                </span>
                <div class="mt-2.5 flex items-center justify-between text-xs font-label-code">
                    <span class="text-emerald-700 dark:text-emerald-400 font-semibold">{{ $reporteVentas['totales']['total_pedidos'] ?? 0 }} pedidos válidos</span>
                    <span class="text-rose-600 dark:text-rose-400 font-semibold">{{ ($reporteCancelados ?? collect())->count() }} cancelados</span>
                </div>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- REPORTE 1: VENTAS POR PERIODO Y SUCURSAL (EXCLUYENDO CANCELADOS) --}}
        {{-- ================================================================= --}}
        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="px-5 py-4 bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-label-code text-[10px] uppercase tracking-widest text-primary font-bold">Reporte 01 · Ingresos Operativos Consolidados</p>
                    <h2 class="text-lg font-bold text-on-surface font-quicksand">Ventas por Periodo y Sucursal (Excluyendo Cancelados)</h2>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="px-3 py-1 rounded-full bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 text-xs font-label-code font-bold">
                        Total Neto: ${{ number_format($reporteVentas['totales']['ingresos_totales'] ?? 0, 2) }} MXN ({{ $reporteVentas['totales']['unidades_vendidas'] ?? 0 }} uds.)
                    </span>
                    <a href="{{ route('admin.reportes.ventas.csv', array_filter(['sucursal_id' => $sucursalSeleccionada, 'fecha_inicio' => $fechaInicio ?? null, 'fecha_fin' => $fechaFin ?? null])) }}"
                       class="btn-glass-surface px-3.5 py-1.5 rounded-xl text-primary text-xs font-label-code font-bold flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px]">download</span>
                        <span>CSV Ventas</span>
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low/70 dark:bg-[#201930]/70 border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Periodo (Mes)</th>
                            <th class="py-3 px-4">Sucursal</th>
                            <th class="py-3 px-4 text-right">Pedidos Válidos</th>
                            <th class="py-3 px-4 text-right">Unidades Vendidas</th>
                            <th class="py-3 px-4 text-right">Subtotal</th>
                            <th class="py-3 px-4 text-right">Descuentos</th>
                            <th class="py-3 px-4 text-right">Ventas Netas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse(($reporteVentas['por_periodo_sucursal'] ?? []) as $filaVenta)
                            <tr class="hover:bg-surface-container-low/50 transition">
                                <td class="py-3 px-4 font-label-code font-bold text-primary">{{ $filaVenta['periodo'] }}</td>
                                <td class="py-3 px-4 font-semibold text-on-surface">{{ $filaVenta['sucursal_nombre'] }}</td>
                                <td class="py-3 px-4 text-right font-tabular-data font-semibold">{{ $filaVenta['total_pedidos'] }}</td>
                                <td class="py-3 px-4 text-right font-tabular-data">{{ $filaVenta['unidades_vendidas'] }}</td>
                                <td class="py-3 px-4 text-right font-label-code text-xs">${{ number_format($filaVenta['subtotal'], 2) }}</td>
                                <td class="py-3 px-4 text-right font-label-code text-xs text-amber-700 dark:text-amber-300">-${{ number_format($filaVenta['descuentos'], 2) }}</td>
                                <td class="py-3 px-4 text-right font-label-code font-bold text-emerald-700 dark:text-emerald-400">${{ number_format($filaVenta['total_ventas'], 2) }} MXN</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-on-surface-variant text-sm">
                                    No se registran ventas confirmadas para el periodo o sucursal seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- REPORTE 2: INVENTARIO ACTUAL POR SUCURSAL (VOLUMEN Y PIEZAS ÚNICAS) --}}
        {{-- ================================================================= --}}
        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs space-y-4">
            <div class="px-5 py-4 bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-label-code text-[10px] uppercase tracking-widest text-primary font-bold">Reporte 02 · Existencias en Bóveda y Certificados COA</p>
                    <h2 class="text-lg font-bold text-on-surface font-quicksand">Inventario Actual por Sucursal (Volumen y Piezas Únicas)</h2>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-label-code font-semibold">
                        Disponibles: {{ $filasInventario->where('estado_stock', 'EN BOVEDA')->count() }}
                    </span>
                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-label-code font-semibold">
                        Bajo Mínimo: {{ $filasInventario->where('estado_stock', 'BAJO MINIMO')->count() }}
                    </span>
                    <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-xs font-label-code font-semibold">
                        Agotados: {{ $filasInventario->where('estado_stock', 'AGOTADO')->count() }}
                    </span>
                    <a href="{{ route('admin.reportes.csv', array_filter(['sucursal_id' => $sucursalSeleccionada, 'tipo_catalogo' => $categoriaSeleccionada])) }}"
                       class="btn-glass-surface px-3.5 py-1.5 rounded-xl text-primary text-xs font-label-code font-bold flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px]">download</span>
                        <span>CSV Inventario</span>
                    </a>
                </div>
            </div>

            {{-- Resumen Agrupado por Sucursal (Volumen vs Piezas Únicas) --}}
            <div class="px-5">
                <div class="overflow-x-auto rounded-xl border border-purple-100 dark:border-purple-800/40">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-surface-container-low/60 dark:bg-[#201930]/60 border-b border-purple-100 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                            <tr>
                                <th class="py-2.5 px-4">Sucursal / Bóveda</th>
                                <th class="py-2.5 px-4 text-right">SKUs Asignados</th>
                                <th class="py-2.5 px-4 text-right">Stock por Volumen</th>
                                <th class="py-2.5 px-4 text-right">Piezas Únicas (1/1 COA)</th>
                                <th class="py-2.5 px-4 text-right">Unidades Totales</th>
                                <th class="py-2.5 px-4 text-right">Valor Tasado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                            @forelse($valoracionSucursales as $suc)
                                <tr class="hover:bg-surface-container-low/40 transition">
                                    <td class="py-2.5 px-4 font-bold text-on-surface">{{ $suc['sucursal_nombre'] }}</td>
                                    <td class="py-2.5 px-4 text-right font-tabular-data">{{ $suc['total_skus'] }}</td>
                                    <td class="py-2.5 px-4 text-right font-tabular-data font-semibold">{{ $suc['unidades_volumen'] ?? $suc['total_unidades'] }} uds.</td>
                                    <td class="py-2.5 px-4 text-right font-label-code text-xs text-primary font-bold">
                                        {{ $suc['piezas_unicas_disponibles'] ?? 0 }} disp. / {{ $suc['piezas_unicas_total'] ?? 0 }} series
                                    </td>
                                    <td class="py-2.5 px-4 text-right font-tabular-data font-bold">{{ $suc['total_unidades'] }}</td>
                                    <td class="py-2.5 px-4 text-right font-label-code font-bold text-on-surface">${{ number_format($suc['valor_total_inventario'], 2) }} MXN</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-6 text-center text-on-surface-variant text-xs">
                                        No hay sucursales activas registradas para el filtro actual.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Detalle de SKUs y Certificados por Sucursal --}}
            <div class="overflow-x-auto border-t border-purple-100 dark:border-purple-800/40">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">SKU</th>
                            <th class="py-3 px-4">Producto</th>
                            <th class="py-3 px-4">Categoría</th>
                            <th class="py-3 px-4">Sucursal</th>
                            <th class="py-3 px-4">Certificado / Serie</th>
                            <th class="py-3 px-4 text-center">Stock Disponible</th>
                            <th class="py-3 px-4 text-right">Precio Unitario</th>
                            <th class="py-3 px-4 text-right">Valor Total</th>
                            <th class="py-3 px-4 text-center">Estatus</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse($filasInventario as $fila)
                            <tr class="hover:bg-surface-container-low/50 transition">
                                <td class="py-3 px-4 font-label-code font-bold text-primary">{{ $fila['sku'] }}</td>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-on-surface">{{ $fila['producto'] }}</div>
                                    <div class="text-xs text-on-surface-variant">{{ $fila['condicion'] }}</div>
                                </td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">{{ $fila['categoria_etiqueta'] }}</td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">{{ $fila['sucursal'] }}</td>
                                <td class="py-3 px-4 font-label-code text-xs text-on-surface-variant">{{ $fila['certificados_coa'] }}</td>
                                <td class="py-3 px-4 text-center font-bold">
                                    {{ $fila['stock_boveda'] }} <span class="text-xs font-normal text-on-surface-variant">/ mín {{ $fila['stock_minimo'] }}</span>
                                </td>
                                <td class="py-3 px-4 text-right font-label-code text-xs text-on-surface">
                                    ${{ number_format($fila['precio_unitario'], 2) }}
                                </td>
                                <td class="py-3 px-4 text-right font-label-code text-xs font-bold text-on-surface">
                                    ${{ number_format($fila['valor_total'], 2) }}
                                </td>
                                <td class="py-3 px-4 text-center">
                                    @if($fila['estado_stock'] === 'AGOTADO')
                                        <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-xs font-bold">AGOTADO</span>
                                    @elseif($fila['estado_stock'] === 'BAJO MINIMO')
                                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">BAJO MÍNIMO</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold">DISPONIBLE</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-8 text-center text-on-surface-variant">
                                    No se encontraron existencias para los criterios seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- REPORTE 3: HISTORIAL DE MOVIMIENTOS DE INVENTARIO                 --}}
        {{-- ================================================================= --}}
        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="px-5 py-4 bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-label-code text-[10px] uppercase tracking-widest text-primary font-bold">Reporte 03 · Kardex Auditado de Almacén</p>
                    <h2 class="text-lg font-bold text-on-surface font-quicksand">Historial de Movimientos de Inventario (Entradas, Salidas y Reintegros por Cancelación)</h2>
                </div>
                <div class="flex flex-wrap items-center gap-2 font-label-code text-[11px]">
                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">
                        Entradas: {{ $reporteMovimientos['resumen']['total_entradas'] ?? 0 }} (+{{ $reporteMovimientos['resumen']['unidades_entradas'] ?? 0 }} uds.)
                    </span>
                    <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-semibold">
                        Salidas: {{ $reporteMovimientos['resumen']['total_salidas'] ?? 0 }} (-{{ $reporteMovimientos['resumen']['unidades_salidas'] ?? 0 }} uds.)
                    </span>
                    <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800 font-semibold">
                        Reintegros Cancelación: {{ $reporteMovimientos['resumen']['total_reintegros_cancelacion'] ?? 0 }} (+{{ $reporteMovimientos['resumen']['unidades_reintegradas'] ?? 0 }} uds.)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low/70 dark:bg-[#201930]/70 border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Fecha</th>
                            <th class="py-3 px-4">Tipo de Movimiento</th>
                            <th class="py-3 px-4">SKU / Producto</th>
                            <th class="py-3 px-4">Sucursal</th>
                            <th class="py-3 px-4 text-right">Cantidad</th>
                            <th class="py-3 px-4">Motivo / Referencia</th>
                            <th class="py-3 px-4">Responsable</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse(($reporteMovimientos['movimientos'] ?? []) as $mov)
                            @php
                                $badgeMov = match ($mov['categoria_movimiento']) {
                                    'reintegro_cancelacion' => 'bg-sky-100 text-sky-800 dark:bg-sky-950/50 dark:text-sky-300',
                                    'entrada' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
                                    'salida' => 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300',
                                    default => 'bg-purple-100 text-purple-800 dark:bg-purple-950/50 dark:text-purple-300',
                                };
                                $signoCant = $mov['categoria_movimiento'] === 'salida' ? '-' : '+';
                            @endphp
                            <tr class="hover:bg-surface-container-low/50 transition">
                                <td class="py-3 px-4 font-label-code text-xs text-on-surface-variant whitespace-nowrap">{{ $mov['fecha'] }}</td>
                                <td class="py-3 px-4">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-label-code font-bold {{ $badgeMov }}">
                                        {{ $mov['etiqueta_movimiento'] }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="font-label-code font-bold text-primary text-xs">{{ $mov['sku'] }}</span>
                                    <div class="text-xs font-semibold text-on-surface">{{ $mov['producto'] }}</div>
                                </td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">{{ $mov['sucursal'] }}</td>
                                <td class="py-3 px-4 text-right font-tabular-data font-bold {{ $mov['categoria_movimiento'] === 'salida' ? 'text-rose-600' : 'text-emerald-700' }}">
                                    {{ $signoCant }}{{ abs((int) $mov['cantidad']) }}
                                </td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant max-w-xs">{{ $mov['motivo'] }}</td>
                                <td class="py-3 px-4 text-xs font-semibold text-on-surface">{{ $mov['responsable'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-on-surface-variant text-sm">
                                    No se registran movimientos de inventario para los filtros seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- REPORTE 4: ÓRDENES DE COMPRA POR PROVEEDOR                        --}}
        {{-- ================================================================= --}}
        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="px-5 py-4 bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-label-code text-[10px] uppercase tracking-widest text-primary font-bold">Reporte 04 · Abastecimiento y Casas Editoriales</p>
                    <h2 class="text-lg font-bold text-on-surface font-quicksand">Órdenes de Compra y Recepciones por Proveedor</h2>
                </div>
                <span class="px-3 py-1 rounded-full bg-purple-100 dark:bg-purple-950/50 text-primary text-xs font-label-code font-bold">
                    {{ $reporteOrdenesProveedor['total_ordenes'] ?? 0 }} recepciones &middot; {{ $reporteOrdenesProveedor['total_unidades'] ?? 0 }} unidades abastecidas
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low/70 dark:bg-[#201930]/70 border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Proveedor / Casa Editorial</th>
                            <th class="py-3 px-4">RFC</th>
                            <th class="py-3 px-4 text-center">Estado</th>
                            <th class="py-3 px-4 text-right">Órdenes / Recepciones</th>
                            <th class="py-3 px-4 text-right">Unidades Recibidas</th>
                            <th class="py-3 px-4">Sucursales Abastecidas</th>
                            <th class="py-3 px-4 text-right">Valor Abastecido</th>
                            <th class="py-3 px-4 text-right">Última Recepción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse(($reporteOrdenesProveedor['por_proveedor'] ?? []) as $provRep)
                            <tr class="hover:bg-surface-container-low/50 transition">
                                <td class="py-3 px-4 font-bold text-on-surface">{{ $provRep['proveedor_nombre'] }}</td>
                                <td class="py-3 px-4 font-label-code text-xs text-primary">{{ $provRep['rfc'] }}</td>
                                <td class="py-3 px-4 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-label-code font-bold {{ $provRep['activo'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $provRep['activo'] ? 'ACTIVO' : 'INACTIVO' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right font-tabular-data font-bold">{{ $provRep['total_ordenes'] }}</td>
                                <td class="py-3 px-4 text-right font-tabular-data font-semibold text-emerald-700">+{{ $provRep['unidades_recibidas'] }}</td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">{{ $provRep['sucursales'] }}</td>
                                <td class="py-3 px-4 text-right font-label-code font-bold">${{ number_format($provRep['monto_estimado'], 2) }} MXN</td>
                                <td class="py-3 px-4 text-right font-label-code text-xs text-on-surface-variant">{{ $provRep['ultima_recepcion'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-8 text-center text-on-surface-variant text-sm">
                                    No se encontraron órdenes de compra o proveedores registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- REPORTE 5: PEDIDOS CANCELADOS CON MOTIVO Y USUARIO RESPONSABLE    --}}
        {{-- ================================================================= --}}
        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="px-5 py-4 bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-label-code text-[10px] uppercase tracking-widest text-rose-600 dark:text-rose-400 font-bold">Reporte 05 · Auditoría de Cancelaciones y Reintegros</p>
                    <h2 class="text-lg font-bold text-on-surface font-quicksand">Pedidos Cancelados con Motivo y Usuario Responsable</h2>
                </div>
                <span class="px-3 py-1 rounded-full bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 text-xs font-label-code font-bold">
                    {{ ($reporteCancelados ?? collect())->count() }} pedido(s) cancelado(s)
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low/70 dark:bg-[#201930]/70 border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Folio</th>
                            <th class="py-3 px-4">Cliente</th>
                            <th class="py-3 px-4">Sucursal</th>
                            <th class="py-3 px-4">Motivo de Cancelación</th>
                            <th class="py-3 px-4">Usuario Responsable</th>
                            <th class="py-3 px-4 text-right">Monto Reintegrado</th>
                            <th class="py-3 px-4 text-right">Fecha Cancelación</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse(($reporteCancelados ?? collect()) as $canc)
                            <tr class="hover:bg-surface-container-low/50 transition">
                                <td class="py-3 px-4 font-label-code font-bold text-rose-600 dark:text-rose-400">{{ $canc['folio'] }}</td>
                                <td class="py-3 px-4 font-semibold text-on-surface">{{ $canc['cliente'] }}</td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">{{ $canc['sucursal'] }}</td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant max-w-xs">{{ $canc['motivo'] }}</td>
                                <td class="py-3 px-4 text-xs">
                                    <span class="font-bold text-on-surface">{{ $canc['usuario_responsable'] }}</span>
                                    <span class="ml-1 px-2 py-0.5 rounded-full bg-purple-100 dark:bg-purple-950/50 text-primary text-[10px] font-label-code font-bold">
                                        {{ $canc['rol_responsable'] }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right font-label-code font-bold text-on-surface">${{ number_format($canc['total'], 2) }} MXN</td>
                                <td class="py-3 px-4 text-right font-label-code text-xs text-on-surface-variant">{{ $canc['fecha_cancelacion'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-on-surface-variant text-sm">
                                    No existen pedidos cancelados para los criterios seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</x-layouts.admin>
