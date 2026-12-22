<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Precio de venta propio de una sucursal, en lugar del del catálogo.
 *
 * @property int $id
 * @property int $sucursal_id
 * @property int $producto_id
 * @property int|null $presentacion_id Nulo: la unidad base.
 * @property string $precio Con impuestos incluidos.
 */
#[Fillable(['sucursal_id', 'presentacion_id', 'precio'])]
class PrecioSucursal extends Model
{
    protected $table = 'precios_sucursal';

    protected static function booted(): void
    {
        // Para el índice único: una sola fila por sucursal y presentación.
        static::saving(function (self $precio): void {
            $precio->setAttribute('presentacion_clave', $precio->presentacion_id ?? 0);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['precio' => 'decimal:2'];
    }
}
