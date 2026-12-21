<?php

namespace App\Modules\Ventas\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $devolucion_id
 * @property int $venta_detalle_id
 * @property string $cantidad
 * @property string $importe
 * @property bool $reingresa_stock Falso si volvió malogrado.
 * @property-read VentaDetalle $detalle
 */
#[Fillable(['venta_detalle_id', 'cantidad', 'importe', 'reingresa_stock'])]
class DevolucionDetalle extends Model
{
    protected $table = 'devolucion_detalles';

    /** @return BelongsTo<VentaDetalle, $this> */
    public function detalle(): BelongsTo
    {
        return $this->belongsTo(VentaDetalle::class, 'venta_detalle_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'importe' => 'decimal:2', 'reingresa_stock' => 'boolean'];
    }
}
