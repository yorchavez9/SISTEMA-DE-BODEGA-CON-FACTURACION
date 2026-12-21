<?php

namespace App\Modules\Inventario\Services;

use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;

/**
 * Lo que entra (cantidad positiva) o sale (negativa) de un producto, siempre en
 * su unidad base.
 */
final readonly class LineaStock
{
    /**
     * @param  string|null  $costo  Costo unitario. Sin él, el movimiento usa el promedio.
     * @param  list<EntradaLote>  $lotes  Al entrar: qué parte vence y cuándo. El resto queda sin fecha.
     * @param  int|null  $deLote  Al salir: el lote del que sale, como al dar de baja lo vencido.
     */
    public function __construct(
        public Producto $producto,
        public Cantidad $cantidad,
        public ?string $costo = null,
        public array $lotes = [],
        public ?int $deLote = null,
    ) {}
}
