<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $conteo_id
 * @property int $producto_id
 * @property string $contada
 * @property string $esperada El stock del sistema cuando se contó.
 * @property int $user_id
 * @property-read Producto $producto
 */
#[Fillable(['producto_id', 'contada', 'esperada', 'user_id'])]
class ConteoDetalle extends Model
{
    protected $table = 'conteo_detalles';

    public function diferencia(): Cantidad
    {
        return Cantidad::de($this->contada)->restar(Cantidad::de($this->esperada));
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['contada' => 'decimal:3', 'esperada' => 'decimal:3'];
    }
}
