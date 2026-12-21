<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Terceros\Models\Cliente;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Carrito guardado para cobrarlo después. No reserva stock ni precios.
 *
 * @property int $id
 * @property int $sucursal_id
 * @property int|null $cliente_id
 * @property string|null $nota
 * @property list<array{producto_id: int, presentacion_id: int|null, cantidad: string, descuento: string}> $lineas
 * @property CarbonImmutable $created_at
 * @property-read Cliente|null $cliente
 * @property-read User $usuario
 */
#[Fillable(['sucursal_id', 'user_id', 'cliente_id', 'nota', 'lineas'])]
class VentaEnEspera extends Model
{
    protected $table = 'ventas_en_espera';

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lineas' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
