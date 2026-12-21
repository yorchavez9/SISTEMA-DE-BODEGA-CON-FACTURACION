<?php

namespace App\Modules\Configuracion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $cod_local Código de establecimiento anexo registrado en SUNAT.
 * @property string|null $direccion
 * @property string|null $ubigeo
 * @property string|null $telefono
 * @property bool $activa
 */
#[Fillable(['nombre', 'cod_local', 'direccion', 'ubigeo', 'telefono', 'activa'])]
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }
}
