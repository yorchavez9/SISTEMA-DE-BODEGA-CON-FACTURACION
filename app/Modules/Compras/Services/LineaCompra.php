<?php

namespace App\Modules\Compras\Services;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;

final readonly class LineaCompra
{
    /**
     * @param  Dinero  $importe  De toda la línea, como figura en el documento.
     * @param  string|null  $venceEl  Solo si el producto controla vencimiento.
     */
    public function __construct(
        public Producto $producto,
        public string $presentacion,
        public Cantidad $cantidad,
        public string $factor,
        public Dinero $importe,
        public ?string $venceEl = null,
        public ?string $lote = null,
    ) {}

    /**
     * En la unidad base del producto.
     *
     * @throws RoundingNecessaryException Si el resultado tiene más de tres decimales.
     */
    public function unidades(): Cantidad
    {
        return Cantidad::de(BigDecimal::of($this->factor)->multipliedBy($this->cantidad->decimal()));
    }

    public function gravada(): bool
    {
        return $this->producto->tip_afe_igv === AfectacionIgv::Gravado;
    }
}
