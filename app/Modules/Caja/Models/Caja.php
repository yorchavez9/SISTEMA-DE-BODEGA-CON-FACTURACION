<?php

namespace App\Modules\Caja\Models;

use App\Modules\Configuracion\Models\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $sucursal_id
 * @property string $nombre
 * @property bool $activa
 * @property-read Sucursal $sucursal
 * @property-read SesionCaja|null $abierta
 */
#[Fillable(['sucursal_id', 'nombre', 'activa'])]
class Caja extends Model
{
    protected $table = 'cajas';

    /** @var array<string, mixed> */
    protected $attributes = ['activa' => true];

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return HasOne<SesionCaja, $this> */
    public function abierta(): HasOne
    {
        return $this->hasOne(SesionCaja::class)->whereNull('cerrada_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }
}
