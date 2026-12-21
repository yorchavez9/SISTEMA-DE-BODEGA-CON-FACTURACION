<?php

namespace App\Modules\Facturacion\Models;

use App\Modules\Facturacion\Enums\Entorno;
use App\Support\Credencial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Acceso a la API de facturación. Hay una sola fila, o ninguna.
 *
 * @property int $id
 * @property string $base_url
 * @property string $api_key
 * @property string $api_secret
 * @property Entorno $entorno
 * @property CarbonImmutable|null $verificada_at Nula si nunca respondió con el RUC de la empresa.
 * @property CarbonImmutable|null $pausada_at La API rechazó el acceso: los envíos esperan.
 * @property string|null $pausa_motivo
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

    /** Acepta envíos ahora. Una pausa dura una hora; al volver a probar la conexión termina antes. */
    public function puedeEnviar(): bool
    {
        return $this->verificada_at !== null && ! $this->pausada_at?->isAfter(now()->subHour());
    }

    public function pausar(string $motivo): void
    {
        $this->forceFill(['pausada_at' => now(), 'pausa_motivo' => Str::limit($motivo, 250, '')])->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'api_key' => Credencial::class,
            'api_secret' => Credencial::class,
            'entorno' => Entorno::class,
            'verificada_at' => 'immutable_datetime',
            'pausada_at' => 'immutable_datetime',
        ];
    }
}
