<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Copia lo vendido: cambiar después el producto no altera la venta.
 *
 * @property int $id
 * @property int $venta_id
 * @property int $producto_id
 * @property string $descripcion
 * @property string $presentacion
 * @property string $unidad_sunat
 * @property string $cantidad En esa presentación.
 * @property string $devuelta
 * @property string $factor Unidades base por presentación.
 * @property string $precio_unitario Con impuestos, por presentación.
 * @property string $descuento De toda la línea.
 * @property AfectacionIgv $tip_afe_igv
 * @property string $base
 * @property string $impuesto IGV o IVAP.
 * @property string $icbper
 * @property string $total
 * @property string|null $costo_unitario Por unidad base; nulo en servicios.
 * @property-read Producto $producto
 */
#[Fillable([
    'producto_id', 'descripcion', 'presentacion', 'unidad_sunat', 'cantidad', 'devuelta', 'factor', 'precio_unitario',
    'descuento', 'tip_afe_igv', 'base', 'impuesto', 'icbper', 'total', 'costo_unitario',
])]
class VentaDetalle extends Model
{
    protected $table = 'venta_detalles';

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'devuelta' => 'decimal:3',
            'factor' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'descuento' => 'decimal:2',
            'tip_afe_igv' => AfectacionIgv::class,
            'base' => 'decimal:2',
            'impuesto' => 'decimal:2',
            'icbper' => 'decimal:2',
            'total' => 'decimal:2',
            'costo_unitario' => 'decimal:6',
        ];
    }
}
