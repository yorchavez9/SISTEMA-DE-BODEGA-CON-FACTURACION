<?php

namespace App\Modules\Inventario\Services;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Support\Cantidad;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Único lugar que cambia existencias. Bloquea las filas, valida el stock,
 * recalcula el costo promedio y escribe el kardex.
 */
class StockService
{
    private const int DECIMALES_COSTO = 6;

    public function __construct(private readonly ControlLotes $lotes) {}

    /**
     * Bloquea las existencias hasta el fin de la transacción, siempre en el
     * mismo orden para que dos operaciones no se esperen mutuamente.
     *
     * @param  list<int>  $productos
     * @return Collection<int, Existencia> Por ID de producto.
     */
    public function bloquear(Sucursal $sucursal, array $productos): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El stock solo se mueve dentro de una transacción.');
        }

        $productos = array_values(array_unique($productos));
        $leer = fn (): Collection => Existencia::query()
            ->where('sucursal_id', $sucursal->id)
            ->whereIn('producto_id', $productos)
            ->orderBy('producto_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('producto_id');

        $existencias = $leer();
        $faltantes = array_diff($productos, $existencias->keys()->all());

        if ($faltantes === []) {
            return $existencias;
        }

        Existencia::query()->insertOrIgnore(array_map(fn (int $producto): array => [
            'producto_id' => $producto,
            'sucursal_id' => $sucursal->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], array_values($faltantes)));

        return $leer();
    }

    /**
     * @param  list<LineaStock>  $lineas
     * @return list<MovimientoStock> En el orden de las líneas.
     */
    public function mover(
        Sucursal $sucursal,
        TipoMovimiento $tipo,
        User $usuario,
        array $lineas,
        ?Model $origen = null,
        ?string $motivo = null,
    ): array {
        $existencias = $this->bloquear($sucursal, array_map(fn (LineaStock $linea): int => $linea->producto->id, $lineas));

        return array_map(function (LineaStock $linea) use ($existencias, $sucursal, $tipo, $usuario, $origen, $motivo): MovimientoStock {
            $this->validar($linea);

            $existencia = $existencias[$linea->producto->id];
            $actual = Cantidad::de($existencia->cantidad);
            $saldo = $actual->sumar($linea->cantidad);

            if ($saldo->esNegativa()) {
                throw StockInsuficiente::de($linea->producto, $actual);
            }

            $promedio = BigDecimal::of($existencia->costo_promedio);
            $costo = $linea->costo === null
                ? $promedio
                : BigDecimal::of($linea->costo)->toScale(self::DECIMALES_COSTO, RoundingMode::HalfUp);
            $valor = $actual->decimal()->multipliedBy($promedio)->plus($linea->cantidad->decimal()->multipliedBy($costo));

            if ($valor->isNegative()) {
                // Se retira a su costo original más de lo que vale el resto: sale al promedio.
                $costo = $promedio;
            } elseif (! $saldo->esCero()) {
                $promedio = $valor->dividedBy($saldo->decimal(), self::DECIMALES_COSTO, RoundingMode::HalfUp);
            }

            $existencia->forceFill(['cantidad' => (string) $saldo, 'costo_promedio' => (string) $promedio])->save();

            $lotes = $linea->producto->controla_vencimiento ? $this->lotes->preparar($linea, $sucursal->id, $saldo, $origen) : [];
            $movimiento = MovimientoStock::create([
                'producto_id' => $linea->producto->id,
                'sucursal_id' => $sucursal->id,
                'user_id' => $usuario->id,
                'tipo' => $tipo,
                'cantidad' => (string) $linea->cantidad,
                'costo_unitario' => (string) $costo,
                'saldo_cantidad' => (string) $saldo,
                'saldo_costo' => (string) $promedio,
                'origen_tipo' => $origen ? Str::snake(class_basename($origen)) : null,
                'origen_id' => $origen?->getKey(),
                'motivo' => $motivo,
                'lotes' => $lotes === [] ? null : $lotes,
            ]);
            $this->lotes->crear($movimiento, $lotes);

            return $movimiento;
        }, $lineas);
    }

    private function validar(LineaStock $linea): void
    {
        $producto = $linea->producto;

        if ($producto->es_servicio) {
            throw new OperacionDeInventarioInvalida("{$producto->nombre} es un servicio y no lleva stock.");
        }

        if ($linea->cantidad->esCero()) {
            throw new OperacionDeInventarioInvalida("Indica una cantidad para {$producto->nombre}.");
        }

        if (! $producto->unidad->permite_decimales && ! $linea->cantidad->esEntera()) {
            throw new OperacionDeInventarioInvalida("{$producto->nombre} se maneja en unidades enteras.");
        }
    }
}
