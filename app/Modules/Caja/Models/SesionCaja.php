<?php

namespace App\Modules\Caja\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Turno de un cajero en una caja, desde la apertura hasta el cierre.
 *
 * @property int $id
 * @property int $caja_id
 * @property int $user_id
 * @property string $monto_apertura
 * @property CarbonImmutable $abierta_at
 * @property CarbonImmutable|null $cerrada_at
 * @property-read Caja $caja
 * @property-read User $usuario
 */
#[Fillable(['caja_id', 'user_id', 'monto_apertura', 'abierta_at'])]
class SesionCaja extends Model
{
    protected $table = 'sesiones_caja';

    /** @return BelongsTo<Caja, $this> */
    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<MovimientoCaja, $this> */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['monto_apertura' => 'decimal:2', 'abierta_at' => 'immutable_datetime', 'cerrada_at' => 'immutable_datetime'];
    }
}
