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
 * @property string|null $efectivo_esperado Se fija al cerrar, igual que lo siguiente.
 * @property string|null $efectivo_contado
 * @property string|null $diferencia Contado menos esperado: negativa si falta dinero.
 * @property array<string, int>|null $arqueo Billetes y monedas contados, por denominación.
 * @property string|null $motivo_diferencia
 * @property int|null $user_cierra_id
 * @property-read Caja $caja
 * @property-read User $usuario
 * @property-read User|null $cerradaPor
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

    /** @return BelongsTo<User, $this> */
    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_cierra_id');
    }

    /** @return HasMany<MovimientoCaja, $this> */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'monto_apertura' => 'decimal:2',
            'abierta_at' => 'immutable_datetime',
            'cerrada_at' => 'immutable_datetime',
            'efectivo_esperado' => 'decimal:2',
            'efectivo_contado' => 'decimal:2',
            'diferencia' => 'decimal:2',
            'arqueo' => 'array',
        ];
    }
}
