<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stock de un producto que vence en una fecha. Solo lo cambia `ControlLotes`.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $sucursal_id
 * @property CarbonImmutable $vence_el
 * @property string|null $codigo
 * @property string $inicial
 * @property string $cantidad Lo que queda.
 * @property int $movimiento_stock_id
 * @property-read Producto $producto
 * @property-read Sucursal $sucursal
 * @property-read MovimientoStock $movimiento
 */
#[Fillable(['producto_id', 'sucursal_id', 'vence_el', 'codigo', 'inicial', 'cantidad', 'movimiento_stock_id'])]
class Lote extends Model
{
    protected $table = 'lotes';

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<MovimientoStock, $this> */
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoStock::class, 'movimiento_stock_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['vence_el' => 'immutable_date', 'inicial' => 'decimal:3', 'cantidad' => 'decimal:3'];
    }
}
