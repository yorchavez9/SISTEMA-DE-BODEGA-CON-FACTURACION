<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Estado de cuenta de {{ $cliente->nombre }}</title>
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
        </style>
    </head>
    <body>
        <script nonce="{{ Vite::cspNonce() }}">addEventListener('load', () => document.fonts.ready.then(() => window.print()));</script>
        <div class="centro">
            <p class="grande">{{ $empresa->nombre_comercial ?? $empresa->razon_social ?? config('app.name') }}</p>
            @if ($empresa->telefono)<p>Tel. {{ $empresa->telefono }}</p>@endif
        </div>
        <p class="aviso">ESTADO DE CUENTA<br>Documento informativo. No es comprobante de pago.</p>
        <p>Cliente: {{ $cliente->nombre }}</p>
        @if ($cliente->num_doc)<p>{{ $cliente->tipo_doc?->etiqueta() }}: {{ $cliente->num_doc }}</p>@endif
        <p>Al {{ now()->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
        <hr>
        <table>
            @foreach ($ventas as $venta)
                <tr><td colspan="2" style="text-align: left; padding-left: 0">{{ $venta->nombre() }} · {{ $venta->created_at->timezone('America/Lima')->format('d/m/Y') }}</td></tr>
                <tr>
                    <td>Total {{ $venta->total }}@if ($venta->vence_el) · {{ $venta->vence_el->isPast() && ! $venta->vence_el->isToday() ? 'venció' : 'vence' }} {{ $venta->vence_el->format('d/m/Y') }}@endif</td>
                    <td>{{ $venta->saldo }}</td>
                </tr>
            @endforeach
        </table>
        <hr>
        <table>
            <tr class="grande"><td>DEBE</td><td>S/ {{ $deuda }}</td></tr>
        </table>
        <hr>
        <p class="centro">Gracias por su preferencia.</p>
    </body>
</html>
