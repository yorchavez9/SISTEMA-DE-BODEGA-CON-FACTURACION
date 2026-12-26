<?php

namespace App\Modules\Configuracion\Models;

use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un RUC. Cada sucursal emite con el de su empresa, y cada empresa tiene su
 * propia cuenta en la API de facturación.
 *
 * @property int $id
 * @property bool $activa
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
 * @property string|null $cuenta_detracciones Cuenta del Banco de la Nación.
 * @property-read ConexionFacturacion|null $conexion
 */
#[Fillable([
    'ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito',
    'telefono', 'email', 'logo_path', 'regimen', 'nrus_categoria', 'igv_tasa', 'modo_envio_boletas', 'hora_resumen', 'cuenta_detracciones', 'activa',
])]
class Empresa extends Model
{
    protected $table = 'empresas';

    /** @var array<string, mixed> */
    protected $attributes = ['activa' => true];

    /** La primera empresa registrada: la que creó la instalación. */
    public static function principal(): self
    {
        return self::query()->orderBy('id')->firstOrFail();
    }

    /** Cómo se la reconoce en pantalla. */
    public function nombre(): string
    {
        return $this->nombre_comercial ?: ($this->razon_social ?: ($this->ruc ?? "Empresa {$this->id}"));
    }

    /**
     * La sucursal principal (0000) está en el domicilio fiscal: si aún no tiene
     * dirección o ubigeo, toma los de la empresa. Nunca pisa lo que ya escribieron.
     */
    public function completarSucursalPrincipal(): void
    {
        if (blank($this->direccion) || blank($this->ubigeo)) {
            return;
        }

        $principal = $this->sucursales()->where('cod_local', Sucursal::COD_PRINCIPAL)->first();

        if ($principal === null || (filled($principal->direccion) && filled($principal->ubigeo))) {
            return;
        }

        $principal->forceFill([
            'direccion' => filled($principal->direccion) ? $principal->direccion : $this->direccion,
            'ubigeo' => filled($principal->ubigeo) ? $principal->ubigeo : $this->ubigeo,
        ])->save();
    }

    /** @return HasMany<Sucursal, $this> */
    public function sucursales(): HasMany
    {
        return $this->hasMany(Sucursal::class);
    }

    /** @return HasOne<ConexionFacturacion, $this> */
    public function conexion(): HasOne
    {
        return $this->hasOne(ConexionFacturacion::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'regimen' => Regimen::class,
            'igv_tasa' => 'decimal:2',
            'sincronizada_at' => 'immutable_datetime',
            'modo_envio_boletas' => ModoEnvioBoletas::class,
        ];
    }
}
