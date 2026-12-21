<?php

namespace App\Modules\Configuracion\Models;

use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sucursal_id
 * @property TipoComprobante $tipo_comprobante
 * @property string $serie
 * @property int $ultimo_correlativo
 * @property Entorno $entorno
 * @property bool $activa
 * @property-read Sucursal $sucursal
 */
#[Fillable(['sucursal_id', 'tipo_comprobante', 'serie', 'ultimo_correlativo', 'entorno', 'activa'])]
class Serie extends Model
{
    protected $table = 'series';

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo_comprobante' => TipoComprobante::class,
            'entorno' => Entorno::class,
            'activa' => 'boolean',
        ];
    }
}
