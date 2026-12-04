<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 · Acceso Denegado | ARCHIVUM — Bibliotheca &amp; Discos</title>

    <script>
        (function () {
            try {
                if (sessionStorage.getItem('archivum_theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@500;600;700&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-purple-50 via-lavender-50 to-slate-100 dark:from-slate-950 dark:via-slate-900 dark:to-purple-950/30 font-quicksand text-slate-900 dark:text-slate-100 antialiased">
    @php
        $user = auth()->user();
        $mensaje = isset($exception) && $exception->getMessage() !== ''
            ? $exception->getMessage()
            : 'Acceso Denegado a Esta Sucursal o Módulo';

        $panelUrl = url('/');
        $panelLabel = 'Volver a la Tienda';

        if ($user) {
            $sucursalParam = $user->sucursal_id ? ['sucursal_id' => $user->sucursal_id] : [];

            if ($user->esAdmin() || $user->esGerente()) {
                $panelUrl = route('admin.dashboard', $sucursalParam);
                $panelLabel = 'Volver a Mi Panel Operativo';
            } elseif ($user->tieneRol('almacen', 'almacenista', 'encargado')) {
                $panelUrl = route('almacen.dashboard', $sucursalParam);
                $panelLabel = 'Volver a Mi Panel Operativo';
            } elseif ($user->tieneRol('ventas', 'vendedor')) {
                $panelUrl = route('ventas.dashboard', $sucursalParam);
                $panelLabel = 'Volver a Mi Panel Operativo';
            } elseif ($user->tieneRol('compras')) {
                $panelUrl = route('compras.dashboard', $sucursalParam);
                $panelLabel = 'Volver a Mi Panel Operativo';
            }

            $rolNombre = $user->roles->pluck('nombre')->implode(', ') ?: 'Usuario';
            $sucursalNombre = $user->sucursal?->nombre ?? 'Global';
        }
    @endphp

    <main class="w-full max-w-lg rounded-3xl bg-white/95 dark:bg-slate-900/95 border border-purple-200/80 dark:border-purple-500/30 shadow-2xl p-8 text-center">
        <div class="mb-5 flex items-center justify-center gap-2 text-xs font-bold tracking-widest uppercase text-purple-700 dark:text-purple-300">
            <span class="material-symbols-outlined text-[18px]">album</span>
            <span>ARCHIVUM — Bibliotheca &amp; Discos</span>
        </div>

        <div class="mx-auto w-16 h-16 rounded-2xl bg-gradient-to-br from-purple-100 to-rose-100 dark:from-purple-500/20 dark:to-rose-500/20 border border-purple-200 dark:border-rose-500/30 flex items-center justify-center text-rose-600 dark:text-rose-400 shadow-sm">
            <span class="material-symbols-outlined text-[34px]">shield_lock</span>
        </div>

        <div class="mt-4 inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800/60 text-[11px] font-bold uppercase tracking-widest text-rose-700 dark:text-rose-300">
            ERROR 403 &middot; ACCESO RESTRINGIDO POR SEGURIDAD
        </div>

        <h1 class="mt-4 text-2xl font-bold text-slate-900 dark:text-white leading-snug">
            {{ $mensaje }}
        </h1>

        @if ($user)
            <div class="mt-6 rounded-2xl bg-purple-50/70 dark:bg-slate-800/70 border border-purple-200/70 dark:border-purple-500/20 p-4 text-left text-sm space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500 dark:text-slate-400">Usuario:</span>
                    <span class="font-semibold text-slate-900 dark:text-white">{{ $user->nombre }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500 dark:text-slate-400">Rol asignado:</span>
                    <span class="font-semibold text-purple-700 dark:text-purple-300">{{ $rolNombre }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500 dark:text-slate-400">Sucursal asignada:</span>
                    <span class="font-semibold text-slate-900 dark:text-white">{{ $sucursalNombre }}</span>
                </div>
                <p class="pt-2 border-t border-purple-200/60 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                    Las políticas de aislamiento multi-esquema impiden consultar o modificar información fuera de tu sede autorizada.
                </p>
            </div>
        @endif

        <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
            <a href="{{ $panelUrl }}"
               class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 dark:bg-purple-600 dark:hover:bg-purple-500 text-white text-sm font-semibold shadow-sm transition inline-flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-[18px]">dashboard</span>
                <span>{{ $panelLabel }}</span>
            </a>
            <button type="button"
                    onclick="(function(){ var ref = document.referrer; if (ref && ref.indexOf(window.location.origin) === 0 && ref !== window.location.href) { window.location.href = ref; } else { window.location.href = '{{ $panelUrl }}'; } })()"
                    class="w-full sm:w-auto px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-medium transition inline-flex items-center justify-center gap-2 cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                <span>Regresar a la Página Anterior</span>
            </button>
        </div>
    </main>
</body>
</html>
