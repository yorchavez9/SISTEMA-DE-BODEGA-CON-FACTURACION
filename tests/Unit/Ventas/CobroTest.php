<?php

namespace Tests\Unit\Ventas;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Services\Cobro;
use App\Modules\Ventas\Services\LineaVenta;
use App\Support\Cantidad;
use App\Support\Dinero;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CobroTest extends TestCase
{
    /** @return array<string, array{string, array<string, string>, bool, string, string, string}> total, entregas, crédito, vuelto, redondeo, saldo */
    public static function validos(): array
    {
        return [
            'efectivo exacto' => ['20.10', ['efectivo' => '20.10'], false, '0.00', '0.00', '0.00'],
            'efectivo con vuelto y redondeo' => ['20.17', ['efectivo' => '50'], false, '29.90', '0.07', '0.00'],
            'yape no redondea' => ['20.17', ['billetera' => '20.17'], false, '0.00', '0.00', '0.00'],
            'mixto redondea solo el efectivo' => ['20.17', ['billetera' => '10', 'efectivo' => '20'], false, '9.90', '0.07', '0.00'],
            'céntimos sueltos se cobran' => ['0.05', ['efectivo' => '0.05'], false, '0.00', '0.00', '0.00'],
            'fiado completo' => ['20.17', [], true, '0.00', '0.00', '20.17'],
            'fiado con adelanto' => ['20.17', ['efectivo' => '5', 'billetera' => '5'], true, '0.00', '0.00', '10.17'],
        ];
    }

    /** @param  array<string, string>  $entregas */
    #[DataProvider('validos')]
    public function test_reparte_el_pago(string $total, array $entregas, bool $credito, string $vuelto, string $redondeo, string $saldo): void
    {
        $cobro = $this->cobro($total, $entregas, $credito);
        $enCaja = Dinero::cero();
        $dado = Dinero::cero();

        foreach ($cobro->pagos as $pago) {
            $enCaja = $enCaja->sumar($pago['monto']);
            $dado = $dado->sumar($pago['vuelto']);
        }

        $this->assertSame([$vuelto, $redondeo, $saldo], [(string) $dado, (string) $cobro->redondeo, (string) $cobro->saldo]);
        $this->assertSame((string) Dinero::de($total), (string) $enCaja->sumar($cobro->redondeo)->sumar($cobro->saldo));
    }

    /** @return array<string, array{string, array<string, string>, bool}> */
    public static function invalidos(): array
    {
        return [
            'nada' => ['10', [], false],
            'falta efectivo' => ['10', ['efectivo' => '9.90'], false],
            'falta yape' => ['10', ['billetera' => '9.99'], false],
            'yape de más' => ['10', ['billetera' => '10.01'], false],
            'efectivo sobrante' => ['10', ['billetera' => '10', 'efectivo' => '5'], false],
            'fiado ya cubierto' => ['10', ['efectivo' => '10'], true],
        ];
    }

    /** @param  array<string, string>  $entregas */
    #[DataProvider('invalidos')]
    public function test_rechaza_pagos_que_no_cuadran(string $total, array $entregas, bool $credito): void
    {
        $this->expectException(OperacionDeVentaInvalida::class);
        $this->cobro($total, $entregas, $credito);
    }

    /** @return array<string, array{AfectacionIgv, bool, string, string, string, string}> afectación, bolsa, tasa, base, impuesto, icbper */
    public static function tratamientos(): array
    {
        return [
            'gravado 18' => [AfectacionIgv::Gravado, false, '18.00', '8.47', '1.53', '0.00'],
            'gravado 10.5' => [AfectacionIgv::Gravado, false, '10.50', '9.05', '0.95', '0.00'],
            'nuevo rus' => [AfectacionIgv::Gravado, false, '0.00', '10.00', '0.00', '0.00'],
            'ivap' => [AfectacionIgv::Ivap, false, '18.00', '9.62', '0.38', '0.00'],
            'ivap en nuevo rus' => [AfectacionIgv::Ivap, false, '0.00', '10.00', '0.00', '0.00'],
            'exonerado' => [AfectacionIgv::Exonerado, false, '18.00', '10.00', '0.00', '0.00'],
            'bolsa' => [AfectacionIgv::Gravado, true, '18.00', '7.63', '1.37', '1.00'],
        ];
    }

    #[DataProvider('tratamientos')]
    public function test_separa_los_impuestos_del_precio(AfectacionIgv $afectacion, bool $bolsa, string $tasa, string $base, string $impuesto, string $icbper): void
    {
        $producto = new Producto(['tip_afe_igv' => $afectacion, 'afecto_icbper' => $bolsa, 'precio_venta' => '5.50']);
        $linea = new LineaVenta($producto, null, Cantidad::de(2), Dinero::de(1), $tasa, '0.50');

        $this->assertSame([$base, $impuesto, $icbper, '10.00'], [(string) $linea->base, (string) $linea->impuesto, (string) $linea->icbper, (string) $linea->total]);
        $this->assertTrue($linea->base->sumar($linea->impuesto)->sumar($linea->icbper)->esIgualA($linea->total));
    }

    /** @param  array<string, string>  $entregas */
    private function cobro(string $total, array $entregas, bool $credito): Cobro
    {
        return new Cobro(Dinero::de($total), array_map(fn (string $tipo, string $monto): array => [
            'metodo' => new MetodoPago(['nombre' => $tipo, 'tipo' => TipoMetodoPago::from($tipo)]),
            'recibido' => Dinero::de($monto),
            'referencia' => null,
        ], array_keys($entregas), $entregas), $credito, '0.10');
    }
}
