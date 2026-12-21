<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\MetodoPago;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $venta_id
 * @property int $metodo_pago_id
 * @property string $monto
 * @property string|null $referencia
 * @property CarbonImmutable|null $anulado_at
 * @property CarbonImmutable $created_at
 * @property-read Venta $venta
 * @property-read MetodoPago $metodo
 * @property-read User $usuario
 */
#[Fillable(['metodo_pago_id', 'sesion_caja_id', 'user_id', 'monto', 'referencia'])]
class Abono extends Model
{
    protected $table = 'abonos';

    /** @return BelongsTo<Venta, $this> */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    /** @return BelongsTo<MetodoPago, $this> */
    public function metodo(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'metodo_pago_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'anulado_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
