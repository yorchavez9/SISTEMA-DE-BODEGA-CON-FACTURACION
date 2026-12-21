<?php

namespace Tests\Unit\Support;

use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\Exception\RoundingNecessaryException;
use PHPUnit\Framework\TestCase;

class DineroTest extends TestCase
{
    public function test_suma_sin_errores_de_coma_flotante(): void
    {
        $this->assertSame('0.30', (string) Dinero::de('0.10')->sumar(Dinero::de('0.20')));
    }

    public function test_calcula_el_vuelto(): void
    {
        $this->assertSame('16.50', (string) Dinero::de(20)->restar(Dinero::de('3.50')));
        $this->assertTrue(Dinero::de(3)->restar(Dinero::de(5))->esNegativo());
    }

    public function test_rechaza_mas_de_dos_decimales(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        Dinero::de('1.005');
    }

    public function test_redondea_medio_centimo_hacia_arriba(): void
    {
        $this->assertSame('1.01', (string) Dinero::redondear('1.005'));
    }

    public function test_se_serializa_como_texto_para_no_perder_precision(): void
    {
        $this->assertSame('{"total":"10.50"}', json_encode(['total' => Dinero::de('10.5')]));
    }

    public function test_calcula_el_importe_de_una_venta_a_granel(): void
    {
        $this->assertSame('8.58', (string) Cantidad::de('0.350')->importe('24.50'));
    }

    public function test_detecta_una_existencia_insuficiente(): void
    {
        $this->assertFalse(Cantidad::de(8)->restar(Cantidad::de(8))->esNegativa());
        $this->assertTrue(Cantidad::de(8)->restar(Cantidad::de('8.001'))->esNegativa());
    }
}
