<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $producto_id
 * @property string $cantidad_enviada
 * @property string|null $cantidad_recibida
 * @property string $costo_unitario
 * @property string|null $motivo_diferencia
 * @property-read Producto $producto
 */
#[Fillable(['producto_id', 'cantidad_enviada', 'cantidad_recibida', 'costo_unitario', 'motivo_diferencia'])]
class TransferenciaDetalle extends Model
{
    protected $table = 'transferencia_detalles';

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cantidad_enviada' => 'decimal:3', 'cantidad_recibida' => 'decimal:3', 'costo_unitario' => 'decimal:6'];
    }
}
