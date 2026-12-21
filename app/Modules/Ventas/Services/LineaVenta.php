<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Importes de una línea. El precio incluye todos los impuestos, así que se
 * separan desde el total y la suma siempre coincide al céntimo.
 */
final readonly class LineaVenta
{
    private const int TASA_IVAP = 4;

    public string $precio;

    public string $factor;

    public Cantidad $unidades;

    public Dinero $bruto;

    public Dinero $total;

    public Dinero $base;

    public Dinero $impuesto;

    public Dinero $icbper;

    /**
     * @param  string  $igvTasa  Cero en Nuevo RUS: tampoco se separa el IVAP.
     * @param  string  $tarifaIcbper  Por bolsa.
     */
    public function __construct(
        public Producto $producto,
        public ?Presentacion $presentacion,
        public Cantidad $cantidad,
        public Dinero $descuento,
        string $igvTasa,
        string $tarifaIcbper,
    ) {
        $this->precio = $presentacion->precio_venta ?? $producto->precioPara($cantidad);
        $this->factor = $presentacion->factor ?? '1.000';
        $this->unidades = Cantidad::de($cantidad->decimal()->multipliedBy($this->factor));
        $this->bruto = $cantidad->importe($this->precio);
        $this->total = $this->bruto->restar($descuento);
        $this->icbper = $producto->afecto_icbper ? $this->unidades->importe($tarifaIcbper) : Dinero::cero();

        $tasa = match (true) {
            $producto->tip_afe_igv === AfectacionIgv::Gravado => BigDecimal::of($igvTasa),
            $producto->tip_afe_igv === AfectacionIgv::Ivap && ! BigDecimal::of($igvTasa)->isZero() => BigDecimal::of(self::TASA_IVAP),
            default => BigDecimal::zero(),
        };
        $neto = $this->total->restar($this->icbper);

        $this->base = Dinero::de($neto->decimal()->dividedBy($tasa->dividedByExact(100)->plus(1), Dinero::DECIMALES, RoundingMode::HalfUp));
        $this->impuesto = $neto->restar($this->base);
    }
}
