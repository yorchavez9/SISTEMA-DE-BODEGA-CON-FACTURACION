<?php

namespace App\Modules\Compras\Models;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Models\MetodoPago;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $compra_id
 * @property int $metodo_pago_id
 * @property int|null $sesion_caja_id Caja de la que salió el dinero.
 * @property string $monto
 * @property string|null $referencia
 * @property CarbonImmutable|null $anulado_at
 * @property CarbonImmutable $created_at
 * @property-read Compra $compra
 * @property-read MetodoPago $metodo
 * @property-read User $usuario
 * @property-read SesionCaja|null $sesion
 */
#[Fillable(['metodo_pago_id', 'sesion_caja_id', 'user_id', 'monto', 'referencia'])]
class PagoProveedor extends Model
{
    protected $table = 'pagos_proveedor';

    /** @return BelongsTo<Compra, $this> */
    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    /** @return BelongsTo<MetodoPago, $this> */
    public function metodo(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'metodo_pago_id');
    }

    /** @return BelongsTo<SesionCaja, $this> */
    public function sesion(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'anulado_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
