<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="google" content="notranslate">

    <!-- Aislamiento de Sesión por Pestaña (sessionStorage) -->
    <x-auth.tab-session-isolation />

    <!-- Script de Inicialización Inmediata de Tema por Pestaña (Zero-FOUC · Default Modo Claro) -->
    <script>
        (function() {
            try {
                const savedTheme = sessionStorage.getItem('archivum_theme');
                if (savedTheme === 'dark') {
                    document.documentElement.classList.add('dark');
                    document.documentElement.classList.remove('light');
                    document.documentElement.setAttribute('data-theme', 'dark');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.classList.add('light');
                    document.documentElement.setAttribute('data-theme', 'light');
                }
            } catch (e) {}
        })();
    </script>

    <title>{{ $title ?? 'ARCHIVUM · Terminal Administrativa y de Catalogación' }}</title>

    <!-- Google Fonts: Quicksand, Barlow Condensed, Newsreader, Roboto Flex -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700&family=Newsreader:ital,wght@0,400;0,500;1,400;1,500&family=Quicksand:wght@400;500;600;700&family=Roboto+Flex:wght@400;500;600&display=swap" rel="stylesheet" />

    <!-- Google Material Symbols Outlined -->
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    <!-- Vite Styles & Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')
</head>
<body class="bg-background text-on-surface antialiased font-quicksand selection:bg-primary-container selection:text-white">

    <!-- Sidebar de Navegación Fija (280px / w-72) -->
    <x-admin.sidebar :active-route="$activeRoute ?? 'dashboard'" />

    <!-- Área de Trabajo Principal Desplazada (pl-72) con Contención de Desborde -->
    <div class="pl-72 min-h-screen flex flex-col min-w-0 flex-1 overflow-x-hidden">

        <!-- Barra Superior Administrativa Fija (left-72) -->
        <x-admin.header :user-name="$userName ?? null" :user-role="$userRole ?? null" />

        <!-- Lienzo de Contenido Operativo -->
        <main id="admin-main-canvas" class="relative min-w-0 flex-1 overflow-x-hidden w-full max-w-full pt-20 px-4 sm:px-6 md:px-8 py-6 bg-background transition-all duration-300 ease-out box-border">
            <!-- Fondo Ambiental Temático de Bóveda y Vinilos (Bibliotheca & Discos) -->
            <x-admin.vault-ambient-background />

            <div id="admin-main-content" class="relative z-10 admin-stage-transition min-w-0 w-full max-w-full box-border overflow-x-hidden">
                @if (session('status'))
                    <div class="mb-6 flex items-center gap-3 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-900 rounded-xl shadow-xs" role="alert">
                        <span class="material-symbols-outlined text-emerald-600 text-xl">check_circle</span>
                        <p class="text-sm font-medium">{{ session('status') }}</p>
                    </div>
                @endif

                @if (session('warning'))
                    <div class="mb-6 flex items-center gap-3 p-4 bg-amber-500/10 border border-amber-500/30 text-amber-900 rounded-xl shadow-xs" role="alert">
                        <span class="material-symbols-outlined text-amber-600 text-xl">warning</span>
                        <p class="text-sm font-medium">{{ session('warning') }}</p>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 p-4 bg-rose-500/10 border border-rose-500/30 text-rose-900 rounded-xl shadow-xs space-y-1" role="alert">
                        @foreach ($errors->all() as $error)
                            <p class="text-sm font-medium">{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                {{ $slot ?? '' }}
                @yield('content')
            </div>
        </main>

        <!-- Micro-Pie de Página Administrativo -->
        <footer class="px-space-lg py-4 border-t border-purple-200/50 dark:border-purple-500/30 bg-surface-container-lowest/70 dark:bg-[#140d20]/80 text-xs font-label-code text-on-surface-variant flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                <span>ARCHIVUM — Bibliotheca &amp; Discos · Sincronizado con Almacén Central</span>
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <a href="{{ route('admin.terminal') }}" class="hover:text-primary font-semibold transition">
                    TERMINAL ARCHIVO v4.8.2-PROD
                </a>
                <span>&middot;</span>
                <a href="{{ route('public.home') }}" class="hover:text-primary transition">
                    Ver Tienda Pública
                </a>
                <span>&middot;</span>
                <a href="{{ route('public.privacidad') }}" class="hover:text-primary font-semibold transition">
                    Aviso de Privacidad
                </a>
            </div>
        </footer>

    </div>

    @stack('scripts')
    <script>
        (function () {
            if (window.__archivumSidebarScrollListenersBound) return;
            window.__archivumSidebarScrollListenersBound = true;

            var helper = window.__archivumSidebarScroll;
            if (!helper) return;

            var scrollTicking = false;

            function bindContainerScroll() {
                var container = helper.getContainer();
                if (!container || container.dataset.scrollBound === '1') return;
                container.dataset.scrollBound = '1';

                container.addEventListener('scroll', function () {
                    if (scrollTicking) return;
                    scrollTicking = true;
                    window.requestAnimationFrame(function () {
                        helper.save();
                        scrollTicking = false;
                    });
                }, { passive: true });
            }

            bindContainerScroll();

            // Guardar scrollTop exactamente al hacer clic en cualquier enlace del sidebar (o navegación interna)
            document.addEventListener('click', function (event) {
                var link = event.target && event.target.closest ? event.target.closest('#admin-sidebar a[href], aside a[href]') : null;
                if (!link) return;
                helper.save();
            }, { capture: true });

            // Respaldo al recargar o abandonar la página (navegaciones MPA, envíos de formularios, redirecciones)
            window.addEventListener('beforeunload', function () {
                helper.save();
            });
            window.addEventListener('pagehide', function () {
                helper.save();
            });

            // Re-verificar tras DOMContentLoaded y tras navegaciones SPA sin alterar window.scrollY
            document.addEventListener('DOMContentLoaded', function () {
                bindContainerScroll();
                helper.restore();
            });
            window.addEventListener('admin-spa-navigated', function () {
                bindContainerScroll();
                helper.restore();
            });
        })();
    </script>
<x-ui.confirm-modal />
<x-ui.numeric-input-guard />
</body>
</html>
