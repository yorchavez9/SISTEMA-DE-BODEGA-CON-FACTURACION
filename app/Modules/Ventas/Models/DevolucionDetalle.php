<?php

namespace App\Modules\Ventas\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $venta_detalle_id
 * @property string $cantidad
 * @property string $importe
 * @property bool $reingresa_stock Falso si volvió malogrado.
 */
#[Fillable(['venta_detalle_id', 'cantidad', 'importe', 'reingresa_stock'])]
class DevolucionDetalle extends Model
{
    protected $table = 'devolucion_detalles';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'importe' => 'decimal:2', 'reingresa_stock' => 'boolean'];
    }
}
