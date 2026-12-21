<?php

namespace App\Modules\Inventario\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Saldo rápido de un producto en una sucursal. La cantidad y el costo solo los
 * cambia `StockService`; la verdad está en `movimientos_stock`.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $sucursal_id
 * @property string $cantidad
 * @property string $costo_promedio
 * @property string $stock_minimo
 * @property string|null $stock_maximo
 */
class Existencia extends Model
{
    protected $table = 'existencias';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'costo_promedio' => 'decimal:6',
            'stock_minimo' => 'decimal:3',
            'stock_maximo' => 'decimal:3',
        ];
    }
}
