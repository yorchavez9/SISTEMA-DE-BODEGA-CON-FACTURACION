<?php

namespace App\Modules\Compras\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $producto_id
 * @property string $presentacion Nombre con el que se compró.
 * @property string $cantidad En esa presentación.
 * @property string $factor Unidades base por presentación.
 * @property string $importe Como figura en el documento.
 * @property string $costo_unitario Por unidad base.
 * @property CarbonImmutable|null $vence_el
 * @property string|null $lote
 * @property-read Producto $producto
 */
#[Fillable(['producto_id', 'presentacion', 'cantidad', 'factor', 'importe', 'costo_unitario', 'vence_el', 'lote'])]
class CompraDetalle extends Model
{
    protected $table = 'compra_detalles';

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function unidades(): Cantidad
    {
        return Cantidad::de(BigDecimal::of($this->cantidad)->multipliedBy($this->factor));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'factor' => 'decimal:3', 'importe' => 'decimal:2', 'costo_unitario' => 'decimal:6', 'vence_el' => 'immutable_date'];
    }
}
