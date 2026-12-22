<?php

namespace Database\Seeders\Demo;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Support\Cantidad;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Seeder;

/**
 * Stock inicial en cada sucursal activa, con costo y, en los perecibles, dos
 * lotes: uno por vencer (para ver las alertas) y otro con fecha holgada.
 * Algunos quedan bajo su stock mínimo a propósito. Solo toca los productos que
 * aún no tienen movimientos en esa sucursal, así que se puede correr de nuevo.
 */
class InventarioDemoSeeder extends Seeder
{
    /** Productos que quedan con poco stock, para ver el aviso de reposición. */
    private const array ESCASOS = ['Shampoo Head & Shoulders 375 ml', 'Mantequilla Laive con sal 200 g', 'Lejía Clorox 1 L'];

    public function run(RegistrarMovimiento $movimientos): void
    {
        $actor = ActorDemo::obtener();
        $productos = Producto::query()->with('unidad')->where('es_servicio', false)->where('activo', true)->orderBy('id')->get();
        $entradas = 0;

        foreach (Sucursal::query()->where('activa', true)->orderBy('id')->get() as $sucursal) {
            $conMovimientos = MovimientoStock::query()->where('sucursal_id', $sucursal->id)->distinct()->pluck('producto_id')->flip();

            foreach ($productos as $producto) {
                if ($conMovimientos->has($producto->id)) {
                    continue;
                }

                [$cantidad, $minimo] = $this->cantidades($producto);
                // Margen de bodega: el costo ronda el 72 % del precio de venta.
                $costo = (string) BigDecimal::of($producto->precio_venta)->multipliedBy('0.72')->toScale(4, RoundingMode::HalfUp);

                if ($producto->controla_vencimiento) {
                    $porVencer = BigDecimal::max(BigDecimal::of($cantidad)->dividedBy(4, 0, RoundingMode::Down), 1);
                    $movimientos->entrada($actor, $sucursal, $producto, Cantidad::de($porVencer), $costo, 'Inventario inicial (demostración)', now()->addDays(3)->toDateString(), 'DEMO-A');
                    $movimientos->entrada($actor, $sucursal, $producto, Cantidad::de(BigDecimal::of($cantidad)->minus($porVencer)), $costo, 'Inventario inicial (demostración)', now()->addDays($this->vidaUtil($producto))->toDateString(), 'DEMO-B');
                    $entradas += 2;
                } else {
                    $movimientos->entrada($actor, $sucursal, $producto, Cantidad::de($cantidad), $costo, 'Inventario inicial (demostración)');
                    $entradas++;
                }

                Existencia::query()->where('sucursal_id', $sucursal->id)->where('producto_id', $producto->id)->update(['stock_minimo' => $minimo]);
            }
        }

        $this->command->info("Inventario: {$entradas} entradas de stock registradas.");
    }

    /** @return array{0: string, 1: string} Cantidad inicial y stock mínimo. */
    private function cantidades(Producto $producto): array
    {
        return match (true) {
            in_array($producto->nombre, self::ESCASOS, true) => ['3', '6'],
            $producto->unidad->codigo_sunat === 'KGM' => ['40', '8'],
            BigDecimal::of($producto->precio_venta)->isLessThan(1) => ['300', '50'],
            BigDecimal::of($producto->precio_venta)->isLessThan(5) => ['60', '12'],
            default => ['24', '6'],
        };
    }

    private function vidaUtil(Producto $producto): int
    {
        return match (true) {
            str_starts_with($producto->nombre, 'Pan') => 4,
            str_contains($producto->nombre, 'Huevo') => 25,
            str_contains($producto->nombre, 'Queso'), str_contains($producto->nombre, 'Jamonada'), str_contains($producto->nombre, 'Hot dog') => 20,
            str_contains($producto->nombre, 'Yogurt'), str_contains($producto->nombre, 'Mantequilla') => 30,
            default => 180,
        };
    }
}
