<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#427431">
    <meta http-equiv="Permissions-Policy" content="contacts=(self)">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'WA Support') }}@isset($title) — {{ $title }}@endisset</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="shortcut icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="apple-touch-icon" href="{{ asset('img/parrot_canada_logo.png') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('css/parrot-app.css') }}?v=5">
    {{-- Alpine from CDN so the mobile menu works even when Vite JS is not served --}}
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    @stack('head')
</head>
<body class="font-sans antialiased text-slate-800" style="font-family: Inter, ui-sans-serif, system-ui, sans-serif;">
    <div class="pcv-app-shell" id="pcvAppShell" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
        <div
            id="pcvSidebarBackdrop"
            x-show="sidebarOpen"
            x-transition.opacity
            x-cloak
            class="pcv-sidebar-backdrop lg:hidden"
            @click="sidebarOpen = false"
        ></div>
        @include('layouts.sidebar')

        <div class="pcv-main-wrap">
            <header class="pcv-topbar">
                <div class="pcv-topbar-left">
                    <button
                        type="button"
                        id="pcvMenuBtn"
                        class="pcv-mobile-nav-btn lg:hidden"
                        aria-label="{{ __('Menu') }}"
                        aria-controls="pcvSidebar"
                        aria-expanded="false"
                    >
                        <i class="fas fa-bars" aria-hidden="true"></i>
                    </button>
                    <div class="pcv-topbar-title min-w-0 flex-1">
                        @isset($header)
                            {{ $header }}
                        @else
                            <h1 class="truncate">{{ $pageTitle ?? config('app.name') }}</h1>
                        @endisset
                    </div>
                </div>
                @isset($headerActions)
                    <div class="pcv-topbar-actions shrink-0">{{ $headerActions }}</div>
                @endisset
            </header>

            <main class="pcv-content">
                @if (session('status'))
                    <div id="pcvFlashStatus" class="mb-3 shrink-0 rounded-lg border border-green-200 bg-green-50 px-4 py-2.5 text-sm font-medium text-green-800 flex items-start justify-between gap-3">
                        <span>{{ session('status') }}</span>
                        <button type="button" class="text-green-700/70 hover:text-green-900 shrink-0" onclick="this.closest('#pcvFlashStatus')?.remove()" aria-label="{{ __('Dismiss') }}">&times;</button>
                    </div>
                    <script>setTimeout(function(){ document.getElementById('pcvFlashStatus')?.remove(); }, 4500);</script>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
    <script>
        // Vanilla fallback so the menu works even if Alpine fails to boot.
        (function () {
            const shell = document.getElementById('pcvAppShell');
            const sidebar = document.getElementById('pcvSidebar');
            const backdrop = document.getElementById('pcvSidebarBackdrop');
            const btn = document.getElementById('pcvMenuBtn');
            if (!shell || !sidebar || !btn) return;

            function setOpen(open) {
                sidebar.classList.toggle('is-open', open);
                document.body.classList.toggle('pcv-nav-open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (backdrop) {
                    backdrop.style.display = open ? 'block' : 'none';
                    backdrop.classList.toggle('is-visible', open);
                }
                // Keep Alpine state in sync when present.
                try {
                    if (shell._x_dataStack && shell._x_dataStack[0]) {
                        shell._x_dataStack[0].sidebarOpen = open;
                    }
                } catch (e) {}
            }

            function isOpen() {
                return sidebar.classList.contains('is-open');
            }

            btn.addEventListener('click', function () {
                setOpen(!isOpen());
            });
            if (backdrop) {
                backdrop.addEventListener('click', function () { setOpen(false); });
            }
            const closeBtn = sidebar.querySelector('.pcv-sidebar-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', function () { setOpen(false); });
            }
            sidebar.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () {
                    if (window.matchMedia('(max-width: 1023px)').matches) {
                        setOpen(false);
                    }
                });
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') setOpen(false);
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
