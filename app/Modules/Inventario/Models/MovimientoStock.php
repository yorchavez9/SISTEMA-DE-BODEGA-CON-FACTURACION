<?php

namespace App\Modules\Inventario\Models;

use App\Models\User;
use App\Modules\Inventario\Enums\TipoMovimiento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Línea del kardex. No se edita ni se borra: un error se compensa con otro
 * movimiento.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $sucursal_id
 * @property int $user_id
 * @property TipoMovimiento $tipo
 * @property string $cantidad Positiva si entra, negativa si sale.
 * @property string $costo_unitario
 * @property string $saldo_cantidad
 * @property string $saldo_costo Costo promedio después del movimiento.
 * @property string|null $origen_tipo
 * @property int|null $origen_id
 * @property string|null $motivo
 * @property list<array{vence_el: string, codigo: string|null, cantidad: string}>|null $lotes Creados (si entra) o consumidos (si sale).
 * @property CarbonImmutable $created_at
 * @property-read User $usuario
 */
#[Fillable([
    'producto_id', 'sucursal_id', 'user_id', 'tipo', 'cantidad', 'costo_unitario', 'saldo_cantidad', 'saldo_costo',
    'origen_tipo', 'origen_id', 'motivo', 'lotes',
])]
class MovimientoStock extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'movimientos_stock';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El kardex no se modifica.'));
        static::deleting(fn () => throw new LogicException('El kardex no se elimina.'));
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
            'tipo' => TipoMovimiento::class,
            'cantidad' => 'decimal:3',
            'costo_unitario' => 'decimal:6',
            'saldo_cantidad' => 'decimal:3',
            'saldo_costo' => 'decimal:6',
            'lotes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
