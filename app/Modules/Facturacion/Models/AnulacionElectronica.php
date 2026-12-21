<?php

namespace App\Modules\Facturacion\Models;

use App\Modules\Facturacion\Enums\EstadoTramite;
use App\Modules\Ventas\Models\Devolucion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baja de una factura, o anulación de una boleta por resumen.
 *
 * @property int $id
 * @property int $comprobante_id
 * @property int $devolucion_id
 * @property string $motivo
 * @property string $clave
 * @property int|null $api_id
 * @property string|null $identificador
 * @property EstadoTramite $estado
 * @property string|null $mensaje
 * @property CarbonImmutable $created_at
 * @property-read Comprobante $comprobante
 * @property-read Devolucion $devolucion
 */
#[Fillable(['comprobante_id', 'devolucion_id', 'motivo', 'clave', 'api_id', 'identificador', 'estado', 'mensaje', 'intentos', 'proximo_intento_at'])]
class AnulacionElectronica extends Model
{
    use SeProcesaPorPasos;

    protected $table = 'anulaciones_electronicas';

    /** @return BelongsTo<Comprobante, $this> */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    /** @return BelongsTo<Devolucion, $this> */
    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(Devolucion::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => EstadoTramite::class, 'proximo_intento_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
