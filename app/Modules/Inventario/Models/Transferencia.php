<?php

namespace App\Modules\Inventario\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Inventario\Enums\EstadoTransferencia;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $sucursal_origen_id
 * @property int $sucursal_destino_id
 * @property EstadoTransferencia $estado
 * @property string|null $nota
 * @property int $user_envia_id
 * @property int|null $user_cierra_id Quien la recibió o la anuló.
 * @property CarbonImmutable|null $cerrada_at
 * @property CarbonImmutable $created_at
 * @property-read Sucursal $origen
 * @property-read Sucursal $destino
 * @property-read User $envia
 */
#[Fillable(['sucursal_origen_id', 'sucursal_destino_id', 'estado', 'nota', 'user_envia_id'])]
class Transferencia extends Model
{
    protected $table = 'transferencias';

    /** @return BelongsTo<Sucursal, $this> */
    public function origen(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_origen_id');
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function destino(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_destino_id');
    }

    /** @return BelongsTo<User, $this> */
    public function envia(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_envia_id');
    }

    /** @return HasMany<GuiaRemision, $this> */
    public function guias(): HasMany
    {
        return $this->hasMany(GuiaRemision::class);
    }

    /** @return HasMany<TransferenciaDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(TransferenciaDetalle::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoTransferencia::class,
            'cerrada_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
