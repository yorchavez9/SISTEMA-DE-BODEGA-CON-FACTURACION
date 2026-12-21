<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\CanalRecordatorio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $cliente_id
 * @property int $user_id
 * @property CanalRecordatorio $canal
 * @property string $deuda Lo que debía al recordárselo.
 * @property CarbonImmutable $created_at
 * @property-read Cliente $cliente
 * @property-read User $usuario
 */
#[Fillable(['cliente_id', 'user_id', 'canal', 'deuda'])]
class RecordatorioDeuda extends Model
{
    protected $table = 'recordatorios_deuda';

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['canal' => CanalRecordatorio::class, 'deuda' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }
}
