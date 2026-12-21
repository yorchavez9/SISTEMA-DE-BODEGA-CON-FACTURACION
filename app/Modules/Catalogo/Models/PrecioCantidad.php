<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Precio por unidad desde cierta cantidad, al vender en la unidad base.
 *
 * @property int $id
 * @property int $producto_id
 * @property string $desde
 * @property string $precio Con impuestos incluidos.
 */
#[Fillable(['desde', 'precio'])]
class PrecioCantidad extends Model
{
    protected $table = 'precios_cantidad';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['desde' => 'decimal:3', 'precio' => 'decimal:2'];
    }
}
