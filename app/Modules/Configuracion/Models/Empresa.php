<?php

namespace App\Modules\Configuracion\Models;

use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabla de una sola fila, creada por la migración.
 *
 * @property int $id
 * @property string|null $ruc
 * @property string|null $razon_social
 * @property string|null $nombre_comercial
 * @property string|null $direccion
 * @property string|null $ubigeo
 * @property string|null $departamento
 * @property string|null $provincia
 * @property string|null $distrito
 * @property string|null $telefono
 * @property string|null $email
 * @property string|null $logo_path
 * @property Regimen|null $regimen
 * @property int|null $nrus_categoria
 * @property string $igv_tasa
 * @property CarbonImmutable|null $sincronizada_at Cuándo confirmó la API el régimen y el IGV.
 * @property ModoEnvioBoletas $modo_envio_boletas
 * @property string $hora_resumen
 */
#[Fillable([
    'ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito',
    'telefono', 'email', 'logo_path', 'regimen', 'nrus_categoria', 'igv_tasa', 'modo_envio_boletas', 'hora_resumen',
])]
class Empresa extends Model
{
    protected $table = 'empresa';

    public static function actual(): self
    {
        return self::query()->firstOrFail();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'regimen' => Regimen::class,
            'igv_tasa' => 'decimal:2',
            'sincronizada_at' => 'immutable_datetime',
            'modo_envio_boletas' => ModoEnvioBoletas::class,
        ];
    }
}
