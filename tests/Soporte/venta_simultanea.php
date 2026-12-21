<?php

/*
 * Lo ejecuta VentasSimultaneasTest en varios procesos a la vez.
 * Uso: php venta_simultanea.php usuario producto uuid [boleta]
 */

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Ventas\Actions\RegistrarVenta;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Services\DatosVenta;
use App\Modules\Ventas\Services\LineaVenta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $usuario, $producto, $uuid] = $argv;
$boleta = ($argv[4] ?? '') === 'boleta';

$linea = new LineaVenta(Producto::query()->findOrFail($producto), null, Cantidad::de(1), Dinero::cero(), '18.00', '0.50');
$datos = new DatosVenta($uuid, $boleta ? DocumentoVenta::Boleta : DocumentoVenta::Nota, $boleta ? ModoEnvioBoletas::Individual : null, null, '18.00', [$linea], [
    ['metodo' => MetodoPago::query()->where('nombre', 'Efectivo')->firstOrFail(), 'recibido' => $linea->total, 'referencia' => null],
], null);

try {
    echo app(RegistrarVenta::class)->ejecutar(User::query()->findOrFail($usuario), Sucursal::query()->firstOrFail(), $datos)->id;
} catch (StockInsuficiente) {
    echo 'agotado';
}
