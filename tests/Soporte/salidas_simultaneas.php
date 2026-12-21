<?php

/*
 * Lo ejecuta ConcurrenciaTest en varios procesos a la vez.
 * Uso: php salidas_simultaneas.php usuario sucursal productoA productoB intentos
 */

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Support\Cantidad;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $usuario, $sucursal, $a, $b, $intentos] = $argv;

$usuario = User::query()->findOrFail($usuario);
$sucursal = Sucursal::query()->findOrFail($sucursal);
$lineas = array_map(
    fn (string $id): LineaStock => new LineaStock(Producto::query()->findOrFail($id), Cantidad::de(-1)),
    [$a, $b],
);
$hechas = 0;

for ($i = 0; $i < (int) $intentos; $i++) {
    try {
        DB::transaction(fn () => app(StockService::class)->mover($sucursal, TipoMovimiento::Salida, $usuario, $lineas, motivo: 'Prueba'), attempts: 3);
        $hechas++;
    } catch (StockInsuficiente) {
        // Es lo esperado cuando se agota.
    }
}

echo $hechas;
