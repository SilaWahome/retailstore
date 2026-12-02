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
    @endphp
    <style>
        :root {
            --brand-primary: {{ $brandColor }};
        }
        .bg-emerald-600 { background-color: var(--brand-primary) !important; }
        .hover\:bg-emerald-700:hover { background-color: color-mix(in srgb, var(--brand-primary) 88%, black) !important; }
        .text-emerald-700 { color: var(--brand-primary) !important; }
        .border-emerald-500 { border-color: var(--brand-primary) !important; }
    </style>
    @inertiaHead
</head>
<body class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 antialiased transition-colors duration-200">
    @inertia
</body>
</html>

