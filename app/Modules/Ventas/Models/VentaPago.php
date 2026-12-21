<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Configuracion\Models\MetodoPago;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $monto Lo que quedó en la caja: recibido menos vuelto.
 * @property string $recibido
 * @property string $vuelto
 * @property string|null $referencia
 * @property-read MetodoPago $metodo
 */
#[Fillable(['metodo_pago_id', 'monto', 'recibido', 'vuelto', 'referencia'])]
class VentaPago extends Model
{
    protected $table = 'venta_pagos';

    /** @return BelongsTo<MetodoPago, $this> */
    public function metodo(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'metodo_pago_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'recibido' => 'decimal:2', 'vuelto' => 'decimal:2'];
    }
}
