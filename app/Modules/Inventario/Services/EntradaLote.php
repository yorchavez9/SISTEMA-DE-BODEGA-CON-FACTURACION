<?php

namespace App\Modules\Inventario\Services;

use App\Support\Cantidad;

/** Parte de una entrada que vence en una fecha. */
final readonly class EntradaLote
{
    /** @param  string  $venceEl  Fecha en formato AAAA-MM-DD. */
    public function __construct(
        public string $venceEl,
        public ?string $codigo,
        public Cantidad $cantidad,
    ) {}
}
