<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $codigo_sunat
 * @property string $nombre
 * @property bool $permite_decimales
 */
class UnidadMedida extends Model
{
    protected $table = 'unidades_medida';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['permite_decimales' => 'boolean'];
    }
}
