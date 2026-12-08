@props([
    'activeRoute' => 'dashboard'
])

@php
    /** @var \App\Models\Usuario|null $authUser */
    $authUser = auth()->user();
    $esAdmin = $authUser?->esAdmin() ?? false;
    $esGerente = ! $esAdmin && ($authUser?->esGerente() ?? false);
    $esVentas = ! $esAdmin && ! $esGerente && ($authUser?->esVentas() ?? false);
    $esAlmacen = ! $esAdmin && ! $esGerente && ($authUser?->tieneRol('almacen', 'encargado') ?? false);
    $esCompras = ! $esAdmin && ! $esGerente && ($authUser?->esCompras() ?? false);

    $sucursalUsuarioSidebar = (! $esAdmin && $authUser?->sucursal_id) ? $authUser->sucursal : null;
    $rutaInicioRol = $authUser?->rutaPanelPorRol() ?? route('public.home');

    $mensajesPendientesCount = 0;
    if (($esAdmin || $esGerente || $esVentas) && \Illuminate\Support\Facades\Schema::hasTable('mensajes_contacto')) {
        $mensajesQuery = \App\Models\MensajeContacto::where('estatus', 'pendiente');
        if (! $esAdmin && $authUser?->sucursal_id) {
            $mensajesQuery->where(function ($q) use ($authUser): void {
                $q->where('sucursal_id', $authUser->sucursal_id)
                    ->orWhereNull('sucursal_id');
            });
        }
        $mensajesPendientesCount = $mensajesQuery->count();
    }
@endphp

<aside id="admin-sidebar" class="fixed left-0 top-0 h-full w-72 bg-surface-container-lowest dark:bg-[#140d20] z-50 flex flex-col justify-between border-r border-purple-200/70 dark:border-purple-500/30 shadow-xs">
    <div id="admin-sidebar-scroll" data-sidebar-scroll class="flex flex-col flex-1 min-h-0 overflow-y-auto no-scrollbar">

        <!-- Cabecera del Sidebar con Logotipo de Archivo -->
        <a href="{{ $rutaInicioRol }}" class="h-16 px-space-lg flex items-center gap-space-sm border-b border-purple-100 dark:border-purple-500/30 hover:bg-surface-container-low dark:hover:bg-[#1b132a] transition shrink-0 group">
            <x-ui.archivum-logo size="md" />
            <div class="flex flex-col">
                <span class="font-brand-serif text-base text-primary dark:text-[#ccbeff] font-bold tracking-[0.2em] leading-none transition-colors group-hover:text-primary">ARCHIVUM</span>
                <span class="font-label-code text-[10px] text-secondary uppercase tracking-widest mt-1">Tienda &amp; Inventario</span>
            </div>
        </a>

        <!-- Navegación Administrativa Principal con Lista Blanca Estricta por Rol -->
        <div class="px-space-md py-space-sm">
            <span class="font-label-sm uppercase tracking-wider text-outline px-space-sm block mb-space-xs font-semibold">
                @if ($esAdmin)
                    Panel de Administración
                @elseif ($esGerente)
                    Gerencia · {{ $sucursalUsuarioSidebar?->nombre ?? 'Sucursal Asignada' }}
                @else
                    Operación de Sede
                @endif
            </span>

            <nav class="flex flex-col gap-space-xs" aria-label="Menú administrativo por rol">

                {{-- 1. DASHBOARD GENERAL Y REPORTES: EXCLUSIVO DE ADMINISTRADOR --}}
                @if ($esAdmin)
                    <a href="{{ route('admin.dashboard') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'dashboard' || request()->routeIs('admin.dashboard') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">dashboard</span>
                        <span>Dashboard General</span>
                    </a>

                    <a href="{{ route('admin.reportes') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'reportes' || request()->routeIs('admin.reportes*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">analytics</span>
                        <span>Reportes &amp; Exportación</span>
                    </a>
                @endif

                {{-- 2. INVENTARIO UNIFICADO Y PRODUCTOS: Administrador, Gerente, Almacén y Compras (Denegado a Ventas) --}}
                @if ($esAdmin || $esGerente || $esAlmacen || $esCompras)
                    <a href="{{ route('admin.productos.index') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'productos' || $activeRoute === 'admin-productos' || request()->routeIs('admin.productos*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">library_add</span>
                        <span>Altas &amp; Bajas de Productos</span>
                    </a>

                    <a href="{{ route('admin.inventario') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'inventario' || request()->routeIs('admin.inventario', 'almacen.dashboard') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                        <span>Inventario Unificado</span>
                    </a>

                    @if ($esAdmin || $esGerente)
                        @php
                            $empleadosBajaQuery = \App\Models\Usuario::on('mysql')
                                ->where('activo', false)
                                ->whereHas('roles', fn ($q) => $q->whereNotIn('nombre', ['cliente', 'Cliente']));
                            if (! $esAdmin && $authUser?->sucursal_id) {
                                $empleadosBajaQuery->where('sucursal_id', $authUser->sucursal_id)
                                    ->whereDoesntHave('roles', fn ($q) => $q->whereIn('nombre', ['administrador', 'Administrador', 'admin', 'gerente', 'Gerente']));
                            }
                            $totalBajasSidebar = \App\Models\Producto::on('mysql')->where('activo', false)->count()
                                + $empleadosBajaQuery->count();
                        @endphp
                        <a href="{{ route('admin.bajas.index') }}"
                           class="flex items-center justify-between gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'admin-bajas' || request()->routeIs('admin.bajas.*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                            <span class="flex items-center gap-space-sm">
                                <span class="material-symbols-outlined text-[20px]">restore_from_trash</span>
                                <span>Archivo de Bajas</span>
                            </span>
                            @if ($totalBajasSidebar > 0)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                    {{ $totalBajasSidebar }}
                                </span>
                            @endif
                        </a>
                    @endif
                @endif

                {{-- Submódulos de Almacén: Ajustes, Recepciones, Transferencias y Envíos (Solo Administrador, Gerente y Almacén; Denegado a Ventas y Compras) --}}
                @if ($esAdmin || $esGerente || $esAlmacen)
                    <a href="{{ route('almacen.ajustes') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'almacen-ajustes' || request()->routeIs('almacen.ajustes*', 'almacen.recepciones*', 'admin.ajustes*', 'admin.recepciones*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">tune</span>
                        <span>Ajustes &amp; Recepciones</span>
                    </a>

                    <a href="{{ route('almacen.transferencias') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'almacen-transferencias' || request()->routeIs('almacen.transferencias*', 'admin.transferencias*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">swap_horiz</span>
                        <span>Transferencias de Stock</span>
                    </a>

                    <a href="{{ route('almacen.envios') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'almacen-envios' || request()->routeIs('almacen.envios*', 'admin.envios*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">local_shipping</span>
                        <span>Envíos &amp; Despacho</span>
                    </a>
                @endif

                {{-- 3. ADMINISTRACIÓN DE VENTAS: Solo Administrador, Gerente y Ventas (Denegado a Almacén y Compras) --}}
                @if ($esAdmin || $esGerente || $esVentas)
                    <a href="{{ route('admin.ventas') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'ventas' && ! request()->routeIs('ventas.devoluciones*', 'admin.devoluciones*', 'ventas.pagos*', 'ventas.promociones*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">point_of_sale</span>
                        <span>Administración de Ventas</span>
                    </a>

                    <a href="{{ route('admin.mensajes') }}"
                       class="flex items-center justify-between gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'mensajes' || request()->routeIs('admin.mensajes*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <div class="flex items-center gap-space-sm">
                            <span class="material-symbols-outlined text-[20px]">mark_chat_unread</span>
                            <span>Mensajes &amp; Consultas</span>
                        </div>
                        @if ($mensajesPendientesCount > 0)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular-data {{ $activeRoute === 'mensajes' || request()->routeIs('admin.mensajes*') ? 'bg-white text-primary' : 'bg-primary-container text-white' }} shadow-2xs">
                                {{ $mensajesPendientesCount }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ route('ventas.pagos') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'ventas-pagos' || request()->routeIs('ventas.pagos*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">payments</span>
                        <span>Validación de Pagos</span>
                    </a>

                    <a href="{{ route('ventas.devoluciones') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'ventas-devoluciones' || request()->routeIs('ventas.devoluciones*', 'admin.devoluciones*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">assignment_return</span>
                        <span>Devoluciones &amp; Garantías</span>
                    </a>

                    <a href="{{ route('ventas.promociones') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'ventas-promociones' || request()->routeIs('ventas.promociones*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">sell</span>
                        <span>Precios &amp; Promociones</span>
                    </a>
                @endif

                {{-- 4. COMPRAS Y PROVEEDORES: Solo Administrador, Gerente y Compras (Denegado a Ventas y Almacén) --}}
                @if ($esAdmin || $esGerente || $esCompras)
                    <a href="{{ route('compras.proveedores') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'proveedores' || request()->routeIs('compras.proveedores*') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">handshake</span>
                        <span>Proveedores</span>
                    </a>

                    <a href="{{ route('compras.ordenes') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'ordenes-compra' || request()->routeIs('compras.ordenes', 'compras.dashboard') ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">receipt_long</span>
                        <span>Órdenes de Compra</span>
                    </a>

                    <a href="{{ route('compras.productos') }}"
                       class="flex items-center gap-space-sm px-space-md py-2 rounded-xl transition-all duration-200 active:scale-95 pl-8 {{ $activeRoute === 'compras-productos' || request()->routeIs('compras.productos*') ? 'sidebar-link-glossy-active font-label-md shadow-xs text-xs' : 'sidebar-link-glossy-idle font-body-md text-xs' }}">
                        <span class="material-symbols-outlined text-[18px]">library_add</span>
                        <span>Catálogo &amp; Nuevos SKUs</span>
                    </a>
                @endif

                {{-- 5. GESTIÓN DE EMPLEADOS (Administrador: global; Gerente: solo personal operativo de su sucursal) --}}
                @if ($esAdmin || $esGerente)
                    <!-- Alta de Empleado -->
                    <a href="{{ route('admin.empleados.alta') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'alta-empleado' ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">person_add</span>
                        <span>Alta de Empleado</span>
                    </a>

                    <!-- Baja / Registro de Personal -->
                    <a href="{{ route('admin.empleados.baja') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'baja-empleado' ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">person_remove</span>
                        <span>Baja de Empleado</span>
                    </a>
                @endif

                {{-- 6. OPCIONES EXCLUSIVAS DE ADMINISTRADOR --}}
                @if ($esAdmin)
                    <!-- Gestión de Sucursales -->
                    <a href="{{ route('admin.sucursales') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'sucursales' ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">store</span>
                        <span>Sucursales &amp; Sedes</span>
                    </a>

                    <!-- Bitácora del Sistema (Audit Log) -->
                    <a href="{{ route('admin.bitacora') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'bitacora' ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">history_edu</span>
                        <span>Bitácora del Sistema</span>
                    </a>

                    <!-- Roles y Permisos -->
                    <a href="{{ route('admin.roles') }}"
                       class="flex items-center gap-space-sm px-space-md py-2.5 rounded-xl transition-all duration-200 active:scale-95 {{ $activeRoute === 'roles' ? 'sidebar-link-glossy-active font-label-md shadow-xs' : 'sidebar-link-glossy-idle font-body-md text-sm' }}">
                        <span class="material-symbols-outlined text-[20px]">admin_panel_settings</span>
                        <span>Roles y Permisos</span>
                    </a>
                @endif

            </nav>
        </div>
    </div>

    <!-- Pie del Sidebar: Estado de Terminal Operativa v4.8.2-PROD (Enlazado y Funcional) -->
    <div class="p-space-md border-t border-purple-100 dark:border-purple-500/30 bg-surface-container-lowest dark:bg-[#140d20]">
        <a href="{{ route('admin.terminal') }}"
           class="sidebar-terminal-glossy p-space-sm rounded-xl flex items-center justify-between group"
           title="Inspeccionar estado del sistema v4.8.2-PROD">
            <div class="flex items-center gap-space-sm">
                <span class="material-symbols-outlined text-primary text-[20px] group-hover:scale-105 transition-transform">security</span>
                <div>
                    <div class="font-label-sm text-on-surface dark:text-stone-100 font-semibold group-hover:text-primary transition-colors">ESTADO DEL SISTEMA</div>
                    <div class="font-label-code text-on-surface-variant dark:text-stone-400 text-[10px]">v4.8.2-PROD</div>
                </div>
            </div>
            <span class="h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-emerald-100 dark:ring-emerald-950" title="Sistema en línea y sincronizado"></span>
        </a>
    </div>
</aside>

{{-- Restauración Síncrona Zero-Flicker de scrollTop del Sidebar antes del primer pintado --}}
<script>
    (function () {
        var STORAGE_KEY = 'archivum_admin_sidebar_scroll_top';

        function getScrollContainer() {
            return document.getElementById('admin-sidebar-scroll')
                || document.querySelector('#admin-sidebar [data-sidebar-scroll]')
                || document.querySelector('aside .overflow-y-auto');
        }

        function ensureActiveLinkVisible(container) {
            if (!container) return;
            var activeLink = container.querySelector('.sidebar-link-glossy-active');
            if (!activeLink) return;

            var containerRect = container.getBoundingClientRect();
            var linkRect = activeLink.getBoundingClientRect();
            if (containerRect.height <= 0) return;

            var padding = 12;
            var isAbove = linkRect.top < containerRect.top + padding;
            var isBelow = linkRect.bottom > containerRect.bottom - padding;

            if (isAbove) {
                container.scrollTop = Math.max(0, container.scrollTop - ((containerRect.top + padding) - linkRect.top));
            } else if (isBelow) {
                container.scrollTop = container.scrollTop + (linkRect.bottom - (containerRect.bottom - padding));
            }
        }

        function restoreSidebarScroll() {
            var container = getScrollContainer();
            if (!container) return;

            var hasSaved = false;
            try {
                var raw = sessionStorage.getItem(STORAGE_KEY);
                if (raw !== null && raw !== '') {
                    var savedTop = parseFloat(raw);
                    if (!isNaN(savedTop) && savedTop >= 0) {
                        container.scrollTop = savedTop;
                        hasSaved = true;
                    }
                }
            } catch (e) {}

            // Si no había posición previa guardada y el enlace activo quedó fuera del área visible,
            // desplazar únicamente el contenedor del sidebar sin mover el scroll general de window.
            if (!hasSaved) {
                ensureActiveLinkVisible(container);
            }
        }

        function saveSidebarScroll() {
            var container = getScrollContainer();
            if (!container) return;
            try {
                sessionStorage.setItem(STORAGE_KEY, String(Math.round(container.scrollTop)));
            } catch (e) {}
        }

        // Ejecutar de inmediato en línea antes del primer pintado del navegador
        restoreSidebarScroll();

        window.__archivumSidebarScroll = {
            key: STORAGE_KEY,
            getContainer: getScrollContainer,
            save: saveSidebarScroll,
            restore: restoreSidebarScroll,
            ensureActiveVisible: ensureActiveLinkVisible
        };
    })();
</script>
