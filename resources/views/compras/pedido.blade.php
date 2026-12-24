<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Pedido para {{ $proveedor }}</title>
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
            <p>{{ $sucursal->nombre }}</p>
        </div>
        <p class="aviso">PEDIDO<br>{{ $proveedor }}</p>
        <p>Fecha: {{ now()->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
        <hr>
        <table>
            @foreach ($productos as $fila)
                <tr>
                    <td>{{ $fila['producto'] }}</td>
                    <td>
                        @if ($fila['paquetes'] !== null)
                            {{ $fila['paquetes'] }} {{ $fila['presentacion'] }}
                        @else
                            {{ rtrim(rtrim($fila['pedir'], '0'), '.') }} {{ $fila['unidad'] }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
        <hr>
        <p class="centro">{{ count($productos) }} {{ count($productos) === 1 ? 'producto' : 'productos' }}</p>
    </body>
</html>
