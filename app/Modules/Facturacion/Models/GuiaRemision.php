<?php

namespace App\Modules\Facturacion\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Ventas\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $empresa_id
 * @property int $sucursal_id Desde donde sale la mercadería.
 * @property int|null $transferencia_id Traslado entre sucursales.
 * @property int|null $venta_id Reparto de una venta al cliente.
 * @property int $serie_id
 * @property int $user_id
 * @property Entorno $entorno
 * @property string $serie
 * @property int $correlativo
 * @property CarbonImmutable $fecha_traslado
 * @property array<string, mixed> $payload Lo que se envía a la API.
 * @property string $clave Idempotency-Key: repetir el envío no crea otra guía.
 * @property int|null $api_id
 * @property EstadoGuia $estado
 * @property string|null $codigo_sunat
 * @property string|null $mensaje
 * @property int $intentos
 * @property CarbonImmutable|null $proximo_intento_at
 * @property CarbonImmutable|null $aceptada_at
 * @property CarbonImmutable $created_at
 * @property-read Sucursal $sucursal
 * @property-read Transferencia|null $transferencia
 * @property-read Venta|null $venta
 * @property-read User $usuario
 */
#[Fillable(['empresa_id', 'sucursal_id', 'transferencia_id', 'venta_id', 'serie_id', 'user_id', 'entorno', 'serie', 'correlativo', 'fecha_traslado', 'payload', 'clave', 'api_id', 'estado', 'codigo_sunat', 'mensaje', 'intentos', 'proximo_intento_at', 'aceptada_at'])]
class GuiaRemision extends Model
{
    protected $table = 'guias_remision';

    public function nombre(): string
    {
        return "Guía {$this->serie}-{$this->correlativo}";
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<Transferencia, $this> */
    public function transferencia(): BelongsTo
    {
        return $this->belongsTo(Transferencia::class);
    }

    /** @return BelongsTo<Venta, $this> */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entorno' => Entorno::class,
            'estado' => EstadoGuia::class,
            'fecha_traslado' => 'immutable_date',
            'payload' => 'array',
            'proximo_intento_at' => 'immutable_datetime',
            'aceptada_at' => 'immutable_datetime',
        ];
    }
}
