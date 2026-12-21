<?php

namespace App\Modules\Caja\Models;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Configuracion\Models\MetodoPago;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sesion_caja_id
 * @property TipoMovimientoCaja $tipo
 * @property string $monto Con signo: negativo si el dinero sale.
 * @property string $concepto
 * @property CarbonImmutable $created_at
 * @property-read MetodoPago $metodo
 * @property-read User $usuario
 */
#[Fillable(['metodo_pago_id', 'user_id', 'tipo', 'monto', 'origen_tipo', 'origen_id', 'concepto'])]
class MovimientoCaja extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'movimientos_caja';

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
        return ['tipo' => TipoMovimientoCaja::class, 'monto' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }
}
