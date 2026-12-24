<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(0.985 0.002 55);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        @php($marca = \App\Modules\Configuracion\Models\Configuracion::marca())
        @php($icono = \App\Modules\Configuracion\Models\Configuracion::urlMarca('icono'))
        <meta name="application-name" content="{{ $marca['nombre'] }}">
        @if ($icono)
            <link rel="icon" href="{{ $icono }}" data-marca>
            <link rel="apple-touch-icon" href="{{ $icono }}" data-marca>
        @else
            <link rel="icon" href="/favicon.ico" sizes="any" data-marca>
            <link rel="icon" href="/favicon.svg" type="image/svg+xml" data-marca>
            <link rel="apple-touch-icon" href="/apple-touch-icon.png" data-marca>
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $marca['nombre'] }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
