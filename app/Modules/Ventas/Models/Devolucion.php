<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\MetodoPago;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $venta_id
 * @property string $motivo
 * @property string $total Valor de lo devuelto.
 * @property string $reembolso Dinero entregado. Lo demás redujo la deuda.
 * @property CarbonImmutable $created_at
 * @property-read MetodoPago|null $metodo
 * @property-read User $usuario
 */
#[Fillable(['user_id', 'metodo_pago_id', 'motivo', 'total', 'reembolso'])]
class Devolucion extends Model
{
    protected $table = 'devoluciones';

    /** @return HasMany<DevolucionDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(DevolucionDetalle::class);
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
        return ['total' => 'decimal:2', 'reembolso' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }
}
