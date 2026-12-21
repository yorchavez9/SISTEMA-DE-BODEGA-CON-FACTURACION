<?php

namespace App\Modules\Documentos\Models;

use App\Support\Credencial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Token de APIsPERU. Hay una sola fila, o ninguna.
 *
 * @property int $id
 * @property string $token
 * @property CarbonImmutable|null $verificada_at
 */
#[Fillable(['token'])]
#[Hidden(['token'])]
class ConexionDocumentos extends Model
{
    protected $table = 'conexion_documentos';

    public static function actual(): ?self
    {
        return self::query()->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'token' => Credencial::class,
            'verificada_at' => 'immutable_datetime',
        ];
    }
}
