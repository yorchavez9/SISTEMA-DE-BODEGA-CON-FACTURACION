<?php

namespace App\Modules\Inventario\Exceptions;

use App\Exceptions\ErrorDeNegocio;
use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;

class StockInsuficiente extends ErrorDeNegocio
{
    public static function de(Producto $producto, Cantidad $disponible): self
    {
        return new self($disponible->esCero()
            ? "{$producto->nombre} está agotado en esta sucursal."
            : "No alcanza el stock de {$producto->nombre}. Quedan {$disponible->legible()}.");
    }
}
