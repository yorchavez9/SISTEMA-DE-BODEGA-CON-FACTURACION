<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Otra forma de vender el producto, como la caja de 24. El stock siempre se
 * lleva en la unidad base.
 *
 * @property int $id
 * @property int $producto_id
 * @property string $nombre
 * @property int $unidad_id
 * @property string $factor Unidades base que contiene.
 * @property string $precio_venta
 */
#[Fillable(['nombre', 'unidad_id', 'factor', 'precio_venta'])]
class Presentacion extends Model
{
    protected $table = 'producto_presentaciones';

    /** @return HasMany<CodigoBarras, $this> */
    public function codigos(): HasMany
    {
        return $this->hasMany(CodigoBarras::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['factor' => 'decimal:3', 'precio_venta' => 'decimal:2'];
    }
}
