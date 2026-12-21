<?php

namespace Tests\Unit\Compras;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Compras\Services\CalculoCompra;
use App\Modules\Compras\Services\LineaCompra;
use App\Support\Cantidad;
use App\Support\Dinero;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalculoCompraTest extends TestCase
{
    /** @return array<string, array{bool, bool, string, string, string}> */
    public static function casos(): array
    {
        // 2 cajas de 12 por S/ 118 gravadas y 24 unidades exoneradas por S/ 24.
        return [
            'con IGV y crédito fiscal' => [true, true, '142.00', '18.00', '4.166667'],
            'con IGV sin crédito' => [true, false, '142.00', '18.00', '4.916667'],
            'sin IGV y crédito fiscal' => [false, true, '163.24', '21.24', '4.916667'],
            'sin IGV sin crédito' => [false, false, '163.24', '21.24', '5.801667'],
        ];
    }

    #[DataProvider('casos')]
    public function test_calcula_total_igv_y_costo_por_unidad(bool $conIgv, bool $credito, string $total, string $impuestos, string $costo): void
    {
        $cajas = $this->linea(AfectacionIgv::Gravado, '2', '12.000', '118.00');
        $exonerado = $this->linea(AfectacionIgv::Exonerado, '24', '1.000', '24.00');
        $calculo = new CalculoCompra([$cajas, $exonerado], '18.00', $conIgv, $credito);

        $this->assertSame([$total, $impuestos], [(string) $calculo->total, (string) $calculo->impuestos]);
        $this->assertTrue($calculo->total->esIgualA($calculo->subtotal->sumar($calculo->impuestos)));
        $this->assertSame($costo, $calculo->costoUnitario($cajas));
        $this->assertSame('1.000000', $calculo->costoUnitario($exonerado));
    }

    public function test_el_total_con_igv_es_la_suma_exacta_de_los_importes(): void
    {
        $lineas = array_map(fn (string $importe): LineaCompra => $this->linea(AfectacionIgv::Gravado, '3', '1.000', $importe), ['0.01', '0.99', '10.10']);
        $calculo = new CalculoCompra($lineas, '10.50', true, true);

        $this->assertSame('11.10', (string) $calculo->total);
        $this->assertSame('1.05', (string) $calculo->impuestos);
    }

    private function linea(AfectacionIgv $afectacion, string $cantidad, string $factor, string $importe): LineaCompra
    {
        return new LineaCompra(new Producto(['tip_afe_igv' => $afectacion]), 'Caja', Cantidad::de($cantidad), $factor, Dinero::de($importe));
    }
}
