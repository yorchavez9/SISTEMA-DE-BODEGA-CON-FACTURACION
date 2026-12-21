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
    /** @param  string|null  $costo  Costo unitario de lo que entra. Las salidas usan el promedio. */
    public function __construct(
        public Producto $producto,
        public Cantidad $cantidad,
        public ?string $costo = null,
    ) {}
}
