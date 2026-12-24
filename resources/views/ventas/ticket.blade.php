@php
    use App\Modules\Ventas\Enums\DocumentoVenta;
    use App\Modules\Facturacion\Enums\EstadoComprobante;
    use App\Support\Cantidad;

    $nota = $venta->tipo_documento === DocumentoVenta::Nota;
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>{{ $venta->nombre() }}</title>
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
            @if ($empresa->nombre_comercial && $empresa->razon_social)<p>{{ $empresa->razon_social }}</p>@endif
            @if ($empresa->ruc)<p>RUC {{ $empresa->ruc }}</p>@endif
            <p>{{ $venta->sucursal->direccion ?? $empresa->direccion }}</p>
            @if ($venta->sucursal->telefono ?? $empresa->telefono)<p>Tel. {{ $venta->sucursal->telefono ?? $empresa->telefono }}</p>@endif
        </div>
        <p class="aviso">
            @if ($nota)
                NOTA DE VENTA<br>Documento interno. No es comprobante de pago.
            @elseif ($venta->comprobante)
                CONSTANCIA DE {{ mb_strtoupper($venta->comprobante->nombre()) }}<br>
                {{ $venta->comprobante->estado === EstadoComprobante::Aceptado ? 'Aceptada por SUNAT.' : 'Comprobante en proceso.' }} Este papel no es el comprobante de pago.
            @else
                {{ mb_strtoupper($venta->tipo_documento->etiqueta()) }} PENDIENTE DE EMISIÓN<br>Esta constancia no es el comprobante de pago.
            @endif
        </p>
        <p>{{ $venta->nombre() }}</p>
        <p>{{ $venta->created_at->timezone('America/Lima')->format('d/m/Y H:i') }} · {{ $venta->sesion->caja->nombre }}</p>
        <p>Atendió: {{ $venta->usuario->name }}</p>
        @if ($venta->cliente)
            <p>Cliente: {{ $venta->cliente->nombre }}</p>
            @if ($venta->cliente->num_doc)<p>{{ $venta->cliente->tipo_doc?->etiqueta() }}: {{ $venta->cliente->num_doc }}</p>@endif
        @endif
        <hr>
        <table>
            @foreach ($venta->detalles as $detalle)
                <tr><td colspan="2" style="text-align: left; white-space: normal; padding-left: 0">{{ $detalle->descripcion }}</td></tr>
                <tr>
                    <td>{{ Cantidad::de($detalle->cantidad)->legible() }} {{ $detalle->presentacion }} × {{ $detalle->precio_unitario }}</td>
                    <td>{{ (string) App\Support\Dinero::de($detalle->total)->sumar(App\Support\Dinero::de($detalle->descuento)) }}</td>
                </tr>
                @if ((float) $detalle->descuento > 0)<tr><td>Descuento</td><td>−{{ $detalle->descuento }}</td></tr>@endif
            @endforeach
        </table>
        <hr>
        <table>
            @if ((float) $venta->impuestos > 0)
                <tr><td>Subtotal</td><td>{{ $venta->subtotal }}</td></tr>
                <tr><td>Impuestos</td><td>{{ $venta->impuestos }}</td></tr>
            @endif
            @if ((float) $venta->icbper > 0)<tr><td>ICBPER</td><td>{{ $venta->icbper }}</td></tr>@endif
            <tr class="grande"><td>TOTAL</td><td>S/ {{ $venta->total }}</td></tr>
            @if ((float) $venta->redondeo > 0)<tr><td>Redondeo a su favor</td><td>−{{ $venta->redondeo }}</td></tr>@endif
            @foreach ($venta->pagos as $pago)
                <tr><td>{{ $pago->metodo->nombre }}</td><td>{{ $pago->recibido }}</td></tr>
                @if ((float) $pago->vuelto > 0)<tr><td>Vuelto</td><td>{{ $pago->vuelto }}</td></tr>@endif
            @endforeach
            @if ($venta->vence_el)
                <tr><td>Quedó a crédito</td><td>{{ $venta->fiado() }}</td></tr>
                <tr><td>Vence</td><td>{{ $venta->vence_el->format('d/m/Y') }}</td></tr>
            @endif
        </table>
        @if ($impresion['mensaje'])<hr><p class="centro">{{ $impresion['mensaje'] }}</p>@endif
    </body>
</html>
