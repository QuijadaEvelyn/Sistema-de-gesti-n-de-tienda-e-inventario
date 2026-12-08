@props([
    'activeBranch' => 'central',
    'userName' => null,
    'userRole' => null,
    'userEmail' => null
])

@php
    /** @var \App\Models\Usuario|null $authUser */
    $authUser = auth()->user();
    $displayName = $userName ?? $authUser?->nombre ?? 'Operador ARCHIVUM';
    $displayEmail = $userEmail ?? $authUser?->email ?? 'operador@archivum.mx';
    $displayRole = $userRole ?? strtoupper($authUser?->roles?->pluck('nombre')->implode(' · ') ?: 'Personal');
    $initials = collect(explode(' ', $displayName))
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->take(2)
        ->implode('') ?: 'AR';

    $esAdminHeader = $authUser?->esAdmin() ?? false;
    $contextoHeaderAdmin = app(\App\Services\SucursalContextoService::class);
    $sucursalesHeaderAdmin = $contextoHeaderAdmin->obtenerSucursalesActivas();
    $sucursalActivaHeader = $contextoHeaderAdmin->resolverSucursalAdmin(request(), $authUser);
    $puedeVerGlobalHeader = $contextoHeaderAdmin->puedeVerVistaGlobal($authUser);
    $tieneSucursalFijaHeader = ! $esAdminHeader && ! empty($authUser?->sucursal_id);
@endphp

<header class="fixed top-0 left-72 right-0 h-16 bg-surface-container-lowest/95 backdrop-blur-md z-40 border-b border-purple-200/70 px-space-lg flex items-center justify-between gap-space-md shadow-xs">

    <!-- Buscador Técnico Rápido (SKU, ISBN, Matriz, Título, Autor) -->
    <div class="flex items-center gap-space-md flex-1 max-w-xl">
        @if ($authUser?->esAdmin() || $authUser?->esGerente() || $authUser?->tieneRol('almacen', 'encargado', 'compras'))
            <form action="{{ route('admin.inventario') }}" method="GET" class="relative w-full">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[18px]">search</span>
                <input
                    type="text"
                    name="buscar"
                    value="{{ request('buscar') }}"
                    placeholder="Buscar por SKU, ISBN, catálogo vinilo, título o autor..."
                    class="w-full bg-surface-container-low pl-10 pr-space-md py-1.5 rounded-lg border border-purple-200/80 font-body-sm text-sm text-on-surface placeholder:text-outline focus:outline-none focus:border-primary focus:bg-white transition-colors"
                />
            </form>
        @elseif ($authUser?->esVentas())
            <form action="{{ route('ventas.pedidos') }}" method="GET" class="relative w-full">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[18px]">search</span>
                <input
                    type="text"
                    name="buscar"
                    value="{{ request('buscar') }}"
                    placeholder="Buscar pedido por folio..."
                    class="w-full bg-surface-container-low pl-10 pr-space-md py-1.5 rounded-lg border border-purple-200/80 font-body-sm text-sm text-on-surface placeholder:text-outline focus:outline-none focus:border-primary focus:bg-white transition-colors"
                />
            </form>
        @endif
    </div>

    <!-- Controles de Cabecera: Retorno a Tienda, Selector/Indicador de Sucursal, Tema, Perfil y Logout -->
    <div class="flex items-center gap-space-md">

        <!-- Botón de Retorno a Portal Público / Tienda -->
        <a href="{{ route('public.home') }}" class="btn-glass-surface flex items-center gap-1.5 text-xs font-label-md px-3 py-1.5 rounded-lg shadow-xs">
            <span class="material-symbols-outlined text-[16px] text-primary">storefront</span>
            <span>Ver Tienda Pública</span>
        </a>

        @if ($tieneSucursalFijaHeader)
            <!-- Indicador fijo de Sucursal Asignada para Gerente y Personal con Sede Fija (sin selector global) -->
            <div class="hidden lg:flex items-center gap-1.5 bg-purple-50/80 dark:bg-[#1b132a] px-3 py-1.5 rounded-lg border border-purple-200/80 dark:border-purple-500/30" title="Sucursal asignada a tu cuenta">
                <span class="material-symbols-outlined text-[16px] text-primary">lock</span>
                <span class="font-label-sm text-on-surface font-semibold text-xs">
                    {{ $sucursalActivaHeader?->nombre ?? $authUser?->sucursal?->nombre ?? 'Sucursal Asignada' }}
                </span>
            </div>
        @else
            <!-- Selector de Sucursal Operativa Síncrono (Administrador o cuentas sin sede fija) -->
            <form method="POST" action="{{ route('sucursal.cambiar') }}" class="hidden lg:flex items-center gap-space-xs bg-surface-container-low px-space-sm py-1 rounded-lg border border-purple-200/80">
                @csrf
                <span class="material-symbols-outlined text-[18px] text-primary">location_on</span>
                <label class="sr-only" for="branch-select">Sucursal activa</label>
                <select
                    id="branch-select"
                    name="sucursal_id"
                    onchange="this.form.submit()"
                    class="bg-transparent font-label-sm text-on-surface font-medium focus:outline-none cursor-pointer pr-space-xs text-xs"
                >
                    @if ($puedeVerGlobalHeader)
                        <option value="all" @selected($sucursalActivaHeader === null)>Todas las Sedes ({{ $sucursalesHeaderAdmin->count() ?: 3 }})</option>
                    @endif
                    @forelse ($sucursalesHeaderAdmin as $sucOp)
                        <option value="{{ $sucOp->id }}" @selected($sucursalActivaHeader?->id === $sucOp->id)>
                            {{ $sucOp->nombre }}
                        </option>
                    @empty
                        <option value="central" {{ $activeBranch === 'central' ? 'selected' : '' }}>Sucursal Central Bellas Artes</option>
                        <option value="coyoacan" {{ $activeBranch === 'coyoacan' ? 'selected' : '' }}>Sucursal Coyoacán</option>
                        <option value="almacen" {{ $activeBranch === 'almacen' ? 'selected' : '' }}>Almacén General</option>
                    @endforelse
                </select>
            </form>
        @endif

        <!-- Conmutador de Tema Claro / Oscuro -->
        <button type="button" id="btn-toggle-theme" class="btn-glass-surface p-2 rounded-lg shadow-xs cursor-pointer" title="Alternar Tema Claro/Oscuro" aria-label="Cambiar tema visual" aria-pressed="false">
            <span class="material-symbols-outlined text-[20px] text-primary">light_mode</span>
        </button>

        <!-- Conmutador de Sonido Háptico / Táctil -->
        <button type="button" id="btn-toggle-audio" class="sound-toggle-btn btn-glass-surface p-2 rounded-lg shadow-xs cursor-pointer opacity-60" title="Activar sonidos táctiles" aria-label="Activar sonidos" aria-pressed="false">
            <span class="material-symbols-outlined text-[20px] text-primary">volume_off</span>
        </button>

        <div class="h-6 w-px bg-purple-200"></div>

        <!-- Cápsula de Usuario Operador y Cierre de Sesión -->
        <div class="flex items-center gap-space-sm pl-space-xs">
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-space-sm hover:opacity-90 transition" title="Editar perfil ({{ $displayRole }})">
                <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs ring-2 ring-primary/30 shadow-2xs">
                    {{ $initials }}
                </div>
                <div class="hidden xl:flex flex-col text-left">
                    <span class="font-label-md text-on-surface leading-tight font-semibold text-xs">{{ $displayName }}</span>
                    <span class="font-label-code text-secondary leading-tight text-[10px]">{{ $displayEmail }}</span>
                </div>
            </a>

            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="p-2 rounded-lg text-outline hover:text-error hover:bg-rose-50 transition" title="Cerrar Sesión">
                    <span class="material-symbols-outlined text-[18px]">logout</span>
                </button>
            </form>
        </div>

    </div>
</header>
