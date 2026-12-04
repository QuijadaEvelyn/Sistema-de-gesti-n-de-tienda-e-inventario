@props([
    'mapId' => 'archivum-mapa-ruta',
    'origenNombre' => 'Sucursal Central Bellas Artes',
    'origenLat' => 19.4352,
    'origenLng' => -99.1412,
    'destinoNombre' => 'Roma Norte, Cuauhtémoc, CDMX (CP 06700)',
    'destinoLat' => 19.4194,
    'destinoLng' => -99.1627,
    'distanciaKm' => 4.2,
    'tiempoEstimado' => '22 min',
    'modoCompacto' => false,
])

@once
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <style>
        .archivum-stop-marker {
            width: 28px;
            height: 28px;
            border-radius: 9999px;
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: #ffffff;
            font-weight: 800;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2.5px solid #ffffff;
            box-shadow: 0 4px 12px rgba(109, 40, 217, 0.45);
        }
        .archivum-stop-marker.destino {
            background: linear-gradient(135deg, #059669, #10b981);
        }
        .archivum-truck-marker {
            width: 38px;
            height: 38px;
            border-radius: 9999px;
            background: #ffffff;
            border: 3px solid #7c3aed;
            box-shadow: 0 6px 18px rgba(109, 40, 217, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: transform 0.1s linear;
        }
    </style>
@endonce

<div id="{{ $mapId }}-wrapper"
     class="rounded-3xl bg-white dark:bg-slate-900 border border-purple-200/80 dark:border-purple-500/30 shadow-lg overflow-hidden">
    {{-- Encabezado --}}
    <div class="px-5 py-4 bg-gradient-to-r from-purple-700 via-indigo-700 to-purple-800 text-white flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-[10px] font-bold uppercase tracking-widest text-purple-200 flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[15px]">local_shipping</span>
                <span>Simulador Logístico Geoespacial · OpenStreetMap + OSRM</span>
            </div>
            <h3 class="text-base font-bold mt-0.5" id="{{ $mapId }}-titulo">
                Ruta de Entrega: {{ $origenNombre }} &rarr; {{ $destinoNombre }}
            </h3>
        </div>
        <div class="flex items-center gap-2">
            <select id="{{ $mapId }}-velocidad"
                    class="px-2.5 py-1.5 rounded-xl bg-white/15 border border-white/25 text-white text-xs font-bold focus:outline-none">
                <option value="1" class="text-slate-900">1x Normal</option>
                <option value="2" selected class="text-slate-900">2x Rápido</option>
                <option value="4" class="text-slate-900">4x Turbo</option>
            </select>
            <button type="button"
                    id="{{ $mapId }}-btn-simular"
                    class="px-3.5 py-1.5 rounded-xl bg-white text-purple-800 hover:bg-purple-50 text-xs font-bold shadow-sm transition inline-flex items-center gap-1.5 cursor-pointer">
                <span class="material-symbols-outlined text-[16px]">play_arrow</span>
                <span>Simular Recorrido de Entrega</span>
            </button>
            <button type="button"
                    id="{{ $mapId }}-btn-reiniciar"
                    title="Reiniciar recorrido"
                    class="px-2.5 py-1.5 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold transition inline-flex items-center cursor-pointer">
                <span class="material-symbols-outlined text-[16px]">replay</span>
            </button>
        </div>
    </div>

    {{-- Mapa + Línea de Tiempo Lateral --}}
    <div class="grid grid-cols-1 {{ $modoCompacto ? 'lg:grid-cols-3' : 'lg:grid-cols-12' }}">
        <div class="{{ $modoCompacto ? 'lg:col-span-2' : 'lg:col-span-8' }} relative">
            <div id="{{ $mapId }}" style="height: {{ $modoCompacto ? '310px' : '380px' }}; width: 100%; z-index: 1;"></div>
        </div>

        <div class="{{ $modoCompacto ? 'lg:col-span-1' : 'lg:col-span-4' }} p-4 bg-purple-50/40 dark:bg-slate-950/60 border-t lg:border-t-0 lg:border-l border-purple-100 dark:border-purple-900/40 flex flex-col justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-purple-700 dark:text-purple-300 mb-3">
                    Progreso de Paradas Logísticas
                </p>
                <ol id="{{ $mapId }}-timeline" class="space-y-3 text-xs">
                    <li data-stop="1" class="flex items-start gap-2.5">
                        <span class="stop-dot shrink-0 w-6 h-6 rounded-full bg-purple-600 text-white font-bold flex items-center justify-center text-[11px]">1</span>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">Pedido preparado en sucursal</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400" id="{{ $mapId }}-stop1-sub">{{ $origenNombre }}</p>
                        </div>
                    </li>
                    <li data-stop="2" class="flex items-start gap-2.5 opacity-60">
                        <span class="stop-dot shrink-0 w-6 h-6 rounded-full bg-slate-300 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold flex items-center justify-center text-[11px]">2</span>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">Salió de centro de distribución</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Centro de Clasificación y Embalaje</p>
                        </div>
                    </li>
                    <li data-stop="3" class="flex items-start gap-2.5 opacity-60">
                        <span class="stop-dot shrink-0 w-6 h-6 rounded-full bg-slate-300 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold flex items-center justify-center text-[11px]">3</span>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">En unidad de reparto local</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Tránsito Regional / En Ruta Local</p>
                        </div>
                    </li>
                    <li data-stop="4" class="flex items-start gap-2.5 opacity-60">
                        <span class="stop-dot shrink-0 w-6 h-6 rounded-full bg-slate-300 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold flex items-center justify-center text-[11px]">4</span>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">¡Paquete entregado en destino!</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400" id="{{ $mapId }}-stop4-sub">{{ $destinoNombre }}</p>
                        </div>
                    </li>
                </ol>
            </div>

            <div class="pt-3 border-t border-purple-200/60 dark:border-purple-900/40">
                <div class="flex items-center justify-between text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">
                    <span>Avance de ruta</span>
                    <span id="{{ $mapId }}-progreso-pct">0%</span>
                </div>
                <div class="w-full h-2 rounded-full bg-purple-200/70 dark:bg-slate-800 overflow-hidden">
                    <div id="{{ $mapId }}-progreso-bar" class="h-full bg-gradient-to-r from-purple-600 to-emerald-500 transition-all duration-150" style="width: 0%;"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Barra Inferior de Métricas en Vivo --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-purple-100 dark:divide-purple-900/40 bg-white dark:bg-slate-900 border-t border-purple-100 dark:border-purple-900/40 text-center">
        <div class="p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Distancia Total</p>
            <p id="{{ $mapId }}-metric-km" class="text-sm font-bold text-purple-800 dark:text-purple-300 mt-0.5">{{ $distanciaKm }} km</p>
        </div>
        <div class="p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tiempo Estimado</p>
            <p id="{{ $mapId }}-metric-tiempo" class="text-sm font-bold text-purple-800 dark:text-purple-300 mt-0.5">{{ $tiempoEstimado }}</p>
        </div>
        <div class="p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Paradas Logísticas</p>
            <p class="text-sm font-bold text-purple-800 dark:text-purple-300 mt-0.5">4 paradas</p>
        </div>
        <div class="p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Estado del Envío</p>
            <p id="{{ $mapId }}-metric-estado" class="text-sm font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">Listo para despacho</p>
        </div>
    </div>
</div>

<script>
(function () {
    const mapId = @json($mapId);
    const registryKey = 'archivumMapaRuta_' + mapId.replace(/[^a-zA-Z0-9_]/g, '_');

    function initMapComponent() {
        if (typeof L === 'undefined') {
            setTimeout(initMapComponent, 150);
            return;
        }
        const container = document.getElementById(mapId);
        if (!container || container.dataset.leafletInit === '1') return;
        container.dataset.leafletInit = '1';

        const map = L.map(mapId, { scrollWheelZoom: false }).setView([@json((float)$origenLat), @json((float)$origenLng)], 12);
        L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
            attribution: '&copy; OpenStreetMap &copy; CARTO',
            maxZoom: 19,
        }).addTo(map);

        let routeLayer = null;
        let stopMarkers = [];
        let truckMarker = null;
        let routePoints = [];
        let animTimer = null;
        let animIndex = 0;

        const elTitulo = document.getElementById(mapId + '-titulo');
        const elStop1Sub = document.getElementById(mapId + '-stop1-sub');
        const elStop4Sub = document.getElementById(mapId + '-stop4-sub');
        const elKm = document.getElementById(mapId + '-metric-km');
        const elTiempo = document.getElementById(mapId + '-metric-tiempo');
        const elEstado = document.getElementById(mapId + '-metric-estado');
        const elPct = document.getElementById(mapId + '-progreso-pct');
        const elBar = document.getElementById(mapId + '-progreso-bar');
        const elTimeline = document.getElementById(mapId + '-timeline');
        const btnSimular = document.getElementById(mapId + '-btn-simular');
        const btnReiniciar = document.getElementById(mapId + '-btn-reiniciar');
        const selVelocidad = document.getElementById(mapId + '-velocidad');

        function actualizarTimeline(stopAlcanzado) {
            if (!elTimeline) return;
            const estados = {
                1: 'Preparando en sucursal',
                2: 'En centro de distribución',
                3: 'En unidad de reparto local',
                4: '¡Entregado en destino!',
            };
            if (elEstado) elEstado.textContent = estados[stopAlcanzado] || 'Listo para despacho';

            elTimeline.querySelectorAll('li[data-stop]').forEach((li) => {
                const n = parseInt(li.dataset.stop, 10);
                const dot = li.querySelector('.stop-dot');
                if (n <= stopAlcanzado) {
                    li.classList.remove('opacity-60');
                    if (dot) {
                        dot.className = 'stop-dot shrink-0 w-6 h-6 rounded-full bg-emerald-500 text-white font-bold flex items-center justify-center text-[11px]';
                        dot.textContent = '✓';
                    }
                } else {
                    li.classList.add('opacity-60');
                    if (dot) {
                        dot.className = 'stop-dot shrink-0 w-6 h-6 rounded-full bg-slate-300 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold flex items-center justify-center text-[11px]';
                        dot.textContent = String(n);
                    }
                }
            });
        }

        function limpiarMapa() {
            if (animTimer) { clearInterval(animTimer); animTimer = null; }
            if (routeLayer) { map.removeLayer(routeLayer); routeLayer = null; }
            stopMarkers.forEach((m) => map.removeLayer(m));
            stopMarkers = [];
            if (truckMarker) { map.removeLayer(truckMarker); truckMarker = null; }
        }

        function crearInterpolacionRespaldo(lat1, lng1, lat2, lng2) {
            const pts = [];
            const steps = 60;
            for (let i = 0; i <= steps; i++) {
                const t = i / steps;
                const arc = Math.sin(t * Math.PI) * 0.008;
                pts.push([lat1 + (lat2 - lat1) * t + arc, lng1 + (lng2 - lng1) * t]);
            }
            return pts;
        }

        async function dibujarRuta(cfg) {
            limpiarMapa();
            const oLat = parseFloat(cfg.origen.lat);
            const oLng = parseFloat(cfg.origen.lng);
            const dLat = parseFloat(cfg.destino.lat);
            const dLng = parseFloat(cfg.destino.lng);

            if (elTitulo) elTitulo.textContent = `Ruta de Entrega: ${cfg.origen.nombre} → ${cfg.destino.display_name || cfg.destino.nombre}`;
            if (elStop1Sub) elStop1Sub.textContent = cfg.origen.nombre;
            if (elStop4Sub) elStop4Sub.textContent = cfg.destino.display_name || cfg.destino.nombre;
            if (elKm && cfg.distancia_km) elKm.textContent = `${cfg.distancia_km} km`;
            if (elTiempo && cfg.tiempo_estimado) elTiempo.textContent = cfg.tiempo_estimado;

            let coords = null;
            try {
                const ctrl = new AbortController();
                const timer = setTimeout(() => ctrl.abort(), 3500);
                const url = `https://router.project-osrm.org/route/v1/driving/${oLng},${oLat};${dLng},${dLat}?overview=full&geometries=geojson`;
                const res = await fetch(url, { signal: ctrl.signal });
                clearTimeout(timer);
                if (res.ok) {
                    const data = await res.json();
                    if (data.routes && data.routes[0] && data.routes[0].geometry && data.routes[0].geometry.coordinates) {
                        coords = data.routes[0].geometry.coordinates.map(([lng, lat]) => [lat, lng]);
                        if (elKm && data.routes[0].distance) {
                            elKm.textContent = (data.routes[0].distance / 1000).toFixed(1) + ' km';
                        }
                        if (elTiempo && data.routes[0].duration) {
                            const mins = Math.max(12, Math.round(data.routes[0].duration / 60));
                            elTiempo.textContent = mins >= 60 ? `${Math.floor(mins / 60)} h ${mins % 60} min` : `${mins} min`;
                        }
                    }
                }
            } catch (_) {
                // Respaldo suave si OSRM no responde
            }

            routePoints = (coords && coords.length >= 4) ? coords : crearInterpolacionRespaldo(oLat, oLng, dLat, dLng);

            routeLayer = L.polyline(routePoints, {
                color: '#7c3aed',
                weight: 5,
                opacity: 0.9,
            }).addTo(map);

            const idx2 = Math.floor(routePoints.length * 0.33);
            const idx3 = Math.floor(routePoints.length * 0.67);
            const paradas = [
                { num: 1, pos: routePoints[0], label: `<b>Parada 1 (Origen):</b> ${cfg.origen.nombre}`, cls: '' },
                { num: 2, pos: routePoints[idx2], label: '<b>Parada 2:</b> Centro de Clasificación y Embalaje', cls: '' },
                { num: 3, pos: routePoints[idx3], label: '<b>Parada 3:</b> Tránsito Regional / En Ruta Local', cls: '' },
                { num: 4, pos: routePoints[routePoints.length - 1], label: `<b>Parada 4 (Destino):</b> ${cfg.destino.display_name || cfg.destino.nombre}`, cls: 'destino' },
            ];

            paradas.forEach((p) => {
                const icon = L.divIcon({
                    className: '',
                    html: `<div class="archivum-stop-marker ${p.cls}">${p.num}</div>`,
                    iconSize: [28, 28],
                    iconAnchor: [14, 14],
                });
                const marker = L.marker(p.pos, { icon }).bindPopup(p.label).addTo(map);
                stopMarkers.push(marker);
            });

            const truckIcon = L.divIcon({
                className: '',
                html: '<div class="archivum-truck-marker">🚚</div>',
                iconSize: [38, 38],
                iconAnchor: [19, 19],
            });
            truckMarker = L.marker(routePoints[0], { icon: truckIcon, zIndexOffset: 1000 }).addTo(map);

            map.fitBounds(routeLayer.getBounds(), { padding: [35, 35] });
            animIndex = 0;
            if (elPct) elPct.textContent = '0%';
            if (elBar) elBar.style.width = '0%';
            actualizarTimeline(1);
        }

        function iniciarSimulacion() {
            if (!routePoints.length || !truckMarker) return;
            if (animTimer) clearInterval(animTimer);
            if (animIndex >= routePoints.length - 1) animIndex = 0;

            const speed = parseInt(selVelocidad?.value || '2', 10);
            const step = Math.max(1, Math.round((routePoints.length / 80) * speed));

            animTimer = setInterval(() => {
                animIndex = Math.min(routePoints.length - 1, animIndex + step);
                const pt = routePoints[animIndex];
                truckMarker.setLatLng(pt);

                const pct = Math.round((animIndex / (routePoints.length - 1)) * 100);
                if (elPct) elPct.textContent = pct + '%';
                if (elBar) elBar.style.width = pct + '%';

                if (pct >= 100) {
                    actualizarTimeline(4);
                    clearInterval(animTimer);
                    animTimer = null;
                } else if (pct >= 67) {
                    actualizarTimeline(3);
                } else if (pct >= 33) {
                    actualizarTimeline(2);
                } else {
                    actualizarTimeline(1);
                }
            }, 60);
        }

        function reiniciarSimulacion() {
            if (animTimer) { clearInterval(animTimer); animTimer = null; }
            animIndex = 0;
            if (truckMarker && routePoints.length) {
                truckMarker.setLatLng(routePoints[0]);
            }
            if (elPct) elPct.textContent = '0%';
            if (elBar) elBar.style.width = '0%';
            actualizarTimeline(1);
        }

        btnSimular?.addEventListener('click', iniciarSimulacion);
        btnReiniciar?.addEventListener('click', reiniciarSimulacion);

        window[registryKey] = {
            actualizarRuta: dibujarRuta,
            iniciarSimulacion,
            reiniciarSimulacion,
            invalidateSize: () => map.invalidateSize(),
        };

        dibujarRuta({
            origen: { nombre: @json($origenNombre), lat: @json((float)$origenLat), lng: @json((float)$origenLng) },
            destino: { display_name: @json($destinoNombre), lat: @json((float)$destinoLat), lng: @json((float)$destinoLng) },
            distancia_km: @json($distanciaKm),
            tiempo_estimado: @json($tiempoEstimado),
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMapComponent);
    } else {
        initMapComponent();
    }
})();
</script>
