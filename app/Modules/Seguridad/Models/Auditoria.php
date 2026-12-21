<?php

namespace App\Modules\Seguridad\Models;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Registro de solo escritura: no se edita ni se borra desde la aplicación.
 *
 * @property int $id
 * @property int|null $user_id
 * @property AccionAuditada $accion
 * @property string|null $entidad_tipo
 * @property int|null $entidad_id
 * @property string|null $entidad_nombre
 * @property array<string, mixed>|null $antes
 * @property array<string, mixed>|null $despues
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 * @property-read User|null $usuario
 */
#[Fillable(['user_id', 'accion', 'entidad_tipo', 'entidad_id', 'entidad_nombre', 'antes', 'despues', 'ip'])]
class Auditoria extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'auditorias';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La auditoría no se modifica.'));
        static::deleting(fn () => throw new LogicException('La auditoría no se elimina.'));
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'accion' => AccionAuditada::class,
            'antes' => 'array',
            'despues' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
