<?php

namespace App\Modules\Facturacion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Petición a la API de facturación, sin credenciales. Se borra a los 90 días.
 *
 * @property int $id
 * @property int|null $comprobante_id
 * @property int|null $http_status Nulo si no hubo respuesta.
 */
#[Fillable(['comprobante_id', 'metodo', 'ruta', 'http_status', 'duracion_ms', 'solicitud', 'respuesta', 'error'])]
class ApiLog extends Model
{
    use MassPrunable;

    public const null UPDATED_AT = null;

    protected $table = 'api_logs';

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }
}
