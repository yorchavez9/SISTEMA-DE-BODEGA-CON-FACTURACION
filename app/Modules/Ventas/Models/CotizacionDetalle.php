<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $cotizacion_id
 * @property int $producto_id
 * @property int|null $presentacion_id
 * @property string $descripcion
 * @property string $presentacion
 * @property string $cantidad
 * @property string $precio_unitario
 * @property string $descuento
 * @property string $total
 * @property-read Producto $producto
 */
#[Fillable(['producto_id', 'presentacion_id', 'descripcion', 'presentacion', 'cantidad', 'precio_unitario', 'descuento', 'total'])]
class CotizacionDetalle extends Model
{
    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
