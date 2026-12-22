<?php

namespace App\Modules\Configuracion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $empresa_id Con cuyo RUC emite.
 * @property string $nombre
 * @property string $cod_local Código de establecimiento anexo registrado en SUNAT.
 * @property string|null $direccion
 * @property string|null $ubigeo
 * @property string|null $telefono
 * @property bool $activa
 * @property-read Empresa $empresa
 */
#[Fillable(['empresa_id', 'nombre', 'cod_local', 'direccion', 'ubigeo', 'telefono', 'activa'])]
class Sucursal extends Model
{
    /** Código que SUNAT asigna al domicilio fiscal. */
    public const string COD_PRINCIPAL = '0000';

    protected $table = 'sucursales';

    /** @var array<string, mixed> */
    protected $attributes = ['activa' => true];

    public function esPrincipal(): bool
    {
        return $this->cod_local === self::COD_PRINCIPAL;
    }

    /** @return HasMany<Serie, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(Serie::class);
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }
}
