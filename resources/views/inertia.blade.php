<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ request()->getBaseUrl() }}">
    <title inertia>{{ config('app.name', 'Luxeshop Hospitality POS') }}</title>
    <script>
        (function () {
            const t = localStorage.getItem('theme') || 'dark';
            if (t === 'light') {
                document.documentElement.classList.add('light-theme', 'light');
                document.documentElement.classList.remove('dark');
            } else {
                document.documentElement.classList.add('dark');
                document.documentElement.classList.remove('light-theme', 'light');
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/inertia.js'])
    @php
        $brandColor = (Auth::check() && Auth::user()->tenant && Auth::user()->tenant->brand_color)
            ? Auth::user()->tenant->brand_color
            : '#10b981';
        $brandSecondary = (Auth::check() && Auth::user()->tenant && Auth::user()->tenant->brand_secondary_color)
            ? Auth::user()->tenant->brand_secondary_color
            : '#f59e0b';
    @endphp
    <style>
        :root {
            --brand-primary: {{ $brandColor }};
            --brand-secondary: {{ $brandSecondary }};
        }
        .bg-emerald-600, .bg-indigo-600 { background-color: var(--brand-primary) !important; }
        .hover\:bg-emerald-700:hover, .hover\:bg-indigo-700:hover { background-color: color-mix(in srgb, var(--brand-primary) 88%, black) !important; }
        .text-emerald-700, .text-emerald-600 { color: var(--brand-primary) !important; }
        .border-emerald-500, .border-emerald-600 { border-color: var(--brand-primary) !important; }
        .bg-amber-600 { background-color: var(--brand-secondary) !important; }
        .text-amber-600 { color: var(--brand-secondary) !important; }
        .bg-brand-primary { background-color: var(--brand-primary) !important; }
        .bg-brand-primary-soft { background-color: color-mix(in srgb, var(--brand-primary) 12%, transparent) !important; }
        .border-brand-primary { border-color: var(--brand-primary) !important; }
        .text-brand-primary { color: var(--brand-primary) !important; }
        .bg-brand-secondary { background-color: var(--brand-secondary) !important; }
        .bg-brand-secondary-soft { background-color: color-mix(in srgb, var(--brand-secondary) 14%, transparent) !important; }
        .text-brand-secondary { color: var(--brand-secondary) !important; }
    </style>
    @inertiaHead
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="{{ $brandColor }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Luxeshop">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
</head>
<body class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 antialiased transition-colors duration-200">
    @inertia
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('{{ asset('service-worker.js') }}').catch((err) => {
                    console.warn('PWA service worker registration failed:', err);
                });
            });
        }
        window.__deferredPwaPrompt = null;
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            window.__deferredPwaPrompt = e;
            window.dispatchEvent(new CustomEvent('pwa:installable'));
        });
        window.addEventListener('appinstalled', () => {
            window.__deferredPwaPrompt = null;
            window.dispatchEvent(new CustomEvent('pwa:installed'));
        });
    </script>
</body>
</html>

