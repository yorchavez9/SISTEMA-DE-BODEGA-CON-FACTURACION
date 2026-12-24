<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Etiquetas</title>
        @vite('resources/css/impresion.css')
        <style>
            @page { size: {{ $formato->esHoja() ? 'A4' : $formato->ancho().'mm '.$formato->alto().'mm' }}; margin: 0; }
            * { box-sizing: border-box; }
            html, body { margin: 0; color: #000; font-family: 'IBM Plex Sans Variable', 'Segoe UI', Arial, sans-serif; }
            .hoja { display: grid; grid-template-columns: repeat(3, 70mm); grid-auto-rows: 37mm; padding: 0 0 0 0; }
            .hoja .etiqueta { break-inside: avoid; }
            .hoja .etiqueta:nth-child(24n) { break-after: page; }
            .etiqueta { width: {{ $formato->ancho() }}mm; height: {{ $formato->alto() }}mm; padding: 1.5mm 2mm; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: space-between; text-align: center; }
            .rollo .etiqueta { break-after: page; }
            .rollo .etiqueta:last-child { break-after: auto; }
            .nombre { width: 100%; font-size: 8pt; font-weight: 600; line-height: 1.15; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
            .detalle { font-weight: 600; }
            .precio { font-size: 12pt; font-weight: 700; line-height: 1; }
            .codigo { font-size: 7pt; letter-spacing: .5pt; line-height: 1; }
            svg { display: block; fill: #000; }
        </style>
    </head>
    <body>
        <script nonce="{{ Vite::cspNonce() }}">addEventListener('load', () => document.fonts.ready.then(() => window.print()));</script>
        <main class="{{ $formato->esHoja() ? 'hoja' : 'rollo' }}">
            @foreach ($etiquetas as $etiqueta)
                <div class="etiqueta">
                    <div class="nombre">{{ $etiqueta['nombre'] }}@if ($etiqueta['detalle']) <span class="detalle">· {{ $etiqueta['detalle'] }}</span>@endif</div>
                    @if ($conPrecio)<div class="precio">S/ {{ $etiqueta['precio'] }}</div>@endif
                    {!! App\Support\Code128::svg($etiqueta['codigo'], $etiqueta['modulo'], $altoBarras) !!}
                    <div class="codigo">{{ $etiqueta['codigo'] }}</div>
                </div>
            @endforeach
        </main>
    </body>
</html>
