<?php

namespace App\Modules\Facturacion\Models;

use App\Modules\Facturacion\Enums\Entorno;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Acceso a la API de facturación. Hay una sola fila, o ninguna.
 *
 * @property int $id
 * @property string $base_url
 * @property string $api_key
 * @property string $api_secret
 * @property Entorno $entorno
 * @property CarbonImmutable|null $verificada_at Nula si nunca respondió con el RUC de la empresa.
 */
#[Fillable(['base_url', 'api_key', 'api_secret', 'entorno'])]
#[Hidden(['api_key', 'api_secret'])]
class ConexionFacturacion extends Model
{
    protected $table = 'conexiones_facturacion';

    public static function actual(): ?self
    {
        return self::query()->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'entorno' => Entorno::class,
            'verificada_at' => 'immutable_datetime',
        ];
    }
}
