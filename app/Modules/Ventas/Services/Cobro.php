<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Reparte lo entregado por el cliente: cuánto queda por método, el vuelto, el
 * redondeo del efectivo y lo que se fía.
 */
final readonly class Cobro
{
    /** @var list<array{metodo: MetodoPago, monto: Dinero, recibido: Dinero, vuelto: Dinero, referencia: string|null}> */
    public array $pagos;

    public Dinero $redondeo;

    public Dinero $saldo;

    /** @param  list<array{metodo: MetodoPago, recibido: Dinero, referencia: string|null}>  $entregas */
    public function __construct(Dinero $total, array $entregas, bool $credito, string $monedaMinima)
    {
        $esEfectivo = fn (array $entrega): bool => $entrega['metodo']->tipo === TipoMetodoPago::Efectivo;
        $efectivo = array_values(array_filter($entregas, $esEfectivo));
        $resta = array_reduce(
            array_filter($entregas, fn (array $entrega): bool => ! $esEfectivo($entrega)),
            fn (Dinero $resta, array $entrega): Dinero => $resta->restar($entrega['recibido']),
            $total,
        );

        if (count($efectivo) > 1) {
            throw new OperacionDeVentaInvalida('Junta todo el efectivo en un solo pago.');
        }

        if ($resta->esNegativo()) {
            throw new OperacionDeVentaInvalida('Los pagos superan el total. Solo el efectivo da vuelto.');
        }

        $recibido = $efectivo[0]['recibido'] ?? Dinero::cero();
        $enCaja = $recibido;
        $redondeo = Dinero::cero();

        if ($credito) {
            $resta = $resta->restar($recibido);

            if ($resta->esNegativo() || $resta->esCero()) {
                throw new OperacionDeVentaInvalida('Lo entregado cubre el total: no hay nada que fiar.');
            }
        } else {
            if ($resta->esCero() && $efectivo !== []) {
                throw new OperacionDeVentaInvalida('Los otros pagos ya cubren el total: quita el efectivo.');
            }

            $enCaja = $efectivo === [] ? Dinero::cero() : self::sinCentimos($resta, $monedaMinima);

            if ($enCaja->esMayorQue($recibido) || ($efectivo === [] && ! $resta->esCero())) {
                $falta = $efectivo === [] ? $resta : $enCaja->restar($recibido);

                throw new OperacionDeVentaInvalida("Faltan S/ {$falta} para completar el pago.");
            }

            $redondeo = $resta->restar($enCaja);
            $resta = Dinero::cero();
        }

        $this->redondeo = $redondeo;
        $this->saldo = $resta;
        $this->pagos = array_map(fn (array $entrega): array => [
            'metodo' => $entrega['metodo'],
            'monto' => $esEfectivo($entrega) ? $enCaja : $entrega['recibido'],
            'recibido' => $entrega['recibido'],
            'vuelto' => $esEfectivo($entrega) ? $recibido->restar($enCaja) : Dinero::cero(),
            'referencia' => $entrega['referencia'],
        ], $entregas);
    }

    /** Sin monedas de 1 y 5 céntimos, el efectivo se redondea a favor del cliente. */
    private static function sinCentimos(Dinero $monto, string $monedaMinima): Dinero
    {
        $redondeado = BigDecimal::of($monto->decimal())->dividedBy($monedaMinima, 0, RoundingMode::Down)->multipliedBy($monedaMinima);

        return $redondeado->isZero() ? $monto : Dinero::de($redondeado);
    }
}
