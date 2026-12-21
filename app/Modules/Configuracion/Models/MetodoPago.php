<?php

namespace App\Modules\Configuracion\Models;

use App\Modules\Configuracion\Enums\TipoMetodoPago;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property TipoMetodoPago $tipo
 * @property bool $requiere_referencia
 * @property bool $activo
 */
#[Fillable(['nombre', 'tipo', 'requiere_referencia', 'activo'])]
class MetodoPago extends Model
{
    protected $table = 'metodos_pago';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMetodoPago::class,
            'requiere_referencia' => 'boolean',
            'activo' => 'boolean',
        ];
    }
}
