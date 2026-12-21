<?php

namespace App\Modules\Compras\Services;

use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Totales del documento y costo de cada unidad. El IGV se calcula sobre la
 * suma, como en la factura, para que el total coincida al céntimo.
 */
final readonly class CalculoCompra
{
    public Dinero $subtotal;

    public Dinero $impuestos;

    public Dinero $total;

    private BigDecimal $conIgv;

    /** @param  list<LineaCompra>  $lineas */
    public function __construct(
        array $lineas,
        string $igvTasa,
        private bool $importesConIgv,
        private bool $creditoFiscal,
    ) {
        $this->conIgv = BigDecimal::of($igvTasa)->dividedByExact(100)->plus(1);

        $gravado = Dinero::cero();
        $suma = Dinero::cero();

        foreach ($lineas as $linea) {
            $suma = $suma->sumar($linea->importe);
            $gravado = $linea->gravada() ? $gravado->sumar($linea->importe) : $gravado;
        }

        $this->impuestos = $importesConIgv
            ? $gravado->restar(Dinero::de($gravado->decimal()->dividedBy($this->conIgv, Dinero::DECIMALES, RoundingMode::HalfUp)))
            : Dinero::redondear($gravado->decimal()->multipliedBy($this->conIgv->minus(1)));

        $this->subtotal = $importesConIgv ? $suma->restar($this->impuestos) : $suma;
        $this->total = $this->subtotal->sumar($this->impuestos);
    }

    /** Por unidad base. Incluye el IGV solo si no se recupera como crédito fiscal. */
    public function costoUnitario(LineaCompra $linea): string
    {
        $importe = $linea->importe->decimal();
        $unidades = $linea->unidades()->decimal();

        if ($linea->gravada()) {
            if ($this->importesConIgv && $this->creditoFiscal) {
                $unidades = $unidades->multipliedBy($this->conIgv);
            } elseif (! $this->importesConIgv && ! $this->creditoFiscal) {
                $importe = $importe->multipliedBy($this->conIgv);
            }
        }

        return (string) $importe->dividedBy($unidades, 6, RoundingMode::HalfUp);
    }
}
