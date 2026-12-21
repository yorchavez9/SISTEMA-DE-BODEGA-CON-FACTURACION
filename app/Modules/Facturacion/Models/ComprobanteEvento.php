<?php

namespace App\Modules\Facturacion\Models;

use App\Models\User;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paso en la historia de un comprobante. No se modifica.
 *
 * @property int $id
 * @property EstadoComprobante $estado
 * @property string|null $mensaje
 * @property CarbonImmutable $created_at
 * @property-read User|null $usuario Nulo si lo hizo el sistema.
 */
#[Fillable(['user_id', 'estado', 'mensaje'])]
class ComprobanteEvento extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'comprobante_eventos';

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => EstadoComprobante::class, 'created_at' => 'immutable_datetime'];
    }
}
