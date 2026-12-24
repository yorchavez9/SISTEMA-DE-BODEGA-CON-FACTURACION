<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Cotización {{ $cotizacion->numero() }}</title>
        @vite('resources/css/impresion.css')
        <style>
            @page { size: {{ $impresion['ancho_mm'] }}mm auto; margin: 0; }
            * { box-sizing: border-box; }
            body { width: {{ $impresion['ancho_mm'] }}mm; margin: 0 auto; padding: 3mm; font: {{ $impresion['ancho_mm'] === 58 ? 11 : 12 }}px/1.35 'IBM Plex Sans Variable', 'Segoe UI', Arial, sans-serif; font-weight: 600; color: #000; }
            p { margin: 0; }
            .centro { text-align: center; }
            .grande { font-size: 1.3em; font-weight: 700; }
            .aviso { margin: 2mm 0; padding: 1.5mm; border: 1px solid #000; text-align: center; font-weight: 600; }
            hr { margin: 2mm 0; border: 0; border-top: 1px dashed #000; }
            table { width: 100%; border-collapse: collapse; }
            td { padding: .4mm 0; vertical-align: top; overflow-wrap: anywhere; }
            td:last-child { padding-left: 2mm; text-align: right; white-space: nowrap; }
            .detalle td { padding-top: 0; }
        </style>
    </head>
    <body>
        <script nonce="{{ Vite::cspNonce() }}">addEventListener('load', () => document.fonts.ready.then(() => window.print()));</script>
        <div class="centro">
            <p class="grande">{{ $empresa->nombre_comercial ?? $empresa->razon_social ?? config('app.name') }}</p>
            @if ($empresa->ruc)<p>RUC {{ $empresa->ruc }}</p>@endif
            @if ($empresa->direccion)<p>{{ $empresa->direccion }}</p>@endif
            @if ($empresa->telefono)<p>Tel. {{ $empresa->telefono }}</p>@endif
        </div>
        <p class="aviso">COTIZACIÓN {{ $cotizacion->numero() }}<br>No es comprobante de pago.</p>
        <p>Fecha: {{ $cotizacion->created_at->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
        <p>Válida hasta: {{ $cotizacion->vence_el->format('d/m/Y') }}</p>
        @if ($cotizacion->cliente)
            <p>Cliente: {{ $cotizacion->cliente->nombre }}</p>
            @if ($cotizacion->cliente->num_doc)<p>{{ $cotizacion->cliente->tipo_doc?->etiqueta() }}: {{ $cotizacion->cliente->num_doc }}</p>@endif
        @endif
        <p>Atendió: {{ $cotizacion->usuario->name }}</p>
        <hr>
        <table>
            @foreach ($cotizacion->detalles as $detalle)
                <tr><td colspan="2" style="text-align: left; padding-left: 0">{{ $detalle->descripcion }}</td></tr>
                <tr class="detalle">
                    <td>{{ rtrim(rtrim($detalle->cantidad, '0'), '.') }} {{ $detalle->presentacion }} × {{ $detalle->precio_unitario }}@if ((float) $detalle->descuento > 0) · desc. {{ $detalle->descuento }}@endif</td>
                    <td>{{ $detalle->total }}</td>
                </tr>
            @endforeach
        </table>
        <hr>
        <table>
            @if ((float) $cotizacion->descuento > 0)<tr><td>Descuentos</td><td>-{{ $cotizacion->descuento }}</td></tr>@endif
            @if ((float) $cotizacion->impuestos > 0)
                <tr><td>Subtotal</td><td>{{ $cotizacion->subtotal }}</td></tr>
                <tr><td>IGV {{ rtrim(rtrim($cotizacion->igv_tasa, '0'), '.') }} %</td><td>{{ $cotizacion->impuestos }}</td></tr>
            @endif
            @if ((float) $cotizacion->icbper > 0)<tr><td>ICBPER</td><td>{{ $cotizacion->icbper }}</td></tr>@endif
            <tr class="grande"><td>TOTAL</td><td>S/ {{ $cotizacion->total }}</td></tr>
        </table>
        @if ($cotizacion->nota)
            <hr>
            <p>{{ $cotizacion->nota }}</p>
        @endif
        <hr>
        <p class="centro">Precios sujetos a stock disponible. Gracias por su preferencia.</p>
    </body>
</html>
