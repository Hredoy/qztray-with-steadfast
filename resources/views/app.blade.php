<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- No-flash theme: mirrors useAppearance.ts (cookie `appearance`: light | dark | system) --}}
        <script>
            (function () {
                try {
                    var m = document.cookie.match(/(?:^|; )appearance=([^;]+)/);
                    var a = m ? m[1] : '{{ $appearance ?? "system" }}';
                    var dark = a === 'dark' || (a === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(0.985 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0.005 285);
            }
        </style>

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        @isset($og)
            <meta name="description" content="{{ $og['description'] }}">
            <meta property="og:type" content="product">
            <meta property="og:title" content="{{ $og['title'] }}">
            <meta property="og:description" content="{{ $og['description'] }}">
            <meta property="og:url" content="{{ url()->current() }}">
            @if ($og['image'])
                <meta property="og:image" content="{{ $og['image'] }}">
            @endif
        @endisset

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/logo/kawaiicart-192.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">


        <script src="/qz/promise-polyfill-8.1.3.min.js"></script>
        <script src="/qz/whatwg-fetch-3.0.0.min.js"></script>
        <script src="/qz/qz-tray.js"></script>
        @routes
        @vite(['resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
