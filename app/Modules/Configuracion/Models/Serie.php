<?php

namespace App\Modules\Configuracion\Models;

use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\Comprobante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $empresa_id Copiada de la sucursal: la numeración es única por RUC.
 * @property int $sucursal_id
 * @property TipoComprobante $tipo_comprobante
 * @property string $serie
 * @property int $ultimo_correlativo
 * @property Entorno $entorno
 * @property bool $activa
 * @property CarbonImmutable|null $sincronizada_at Nula si la API aún no la conoce.
 * @property-read Sucursal $sucursal
 * @property-read bool $comprobantes_exists Solo con `withExists`.
 */
#[Fillable(['sucursal_id', 'tipo_comprobante', 'serie', 'ultimo_correlativo', 'entorno', 'activa'])]
class Serie extends Model
{
    protected $table = 'series';

    protected static function booted(): void
    {
        static::saving(function (Serie $serie): void {
            if ($serie->isDirty('sucursal_id') || ! $serie->exists) {
                $serie->empresa_id = (int) Sucursal::query()->whereKey($serie->sucursal_id)->value('empresa_id');
            }
        });
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return HasMany<Comprobante, $this> */
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo_comprobante' => TipoComprobante::class,
            'entorno' => Entorno::class,
            'activa' => 'boolean',
            'sincronizada_at' => 'immutable_datetime',
        ];
    }
}
