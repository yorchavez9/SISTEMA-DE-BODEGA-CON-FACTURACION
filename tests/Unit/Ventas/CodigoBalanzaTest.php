<?php

namespace Tests\Unit\Ventas;

use App\Modules\Ventas\Support\CodigoBalanza;
use PHPUnit\Framework\TestCase;

class CodigoBalanzaTest extends TestCase
{
    public function test_lee_el_producto_y_el_peso_o_el_precio(): void
    {
        $peso = new CodigoBalanza('20', 5, 'peso');
        $lectura = $peso->leer(self::ean('20'.'00012'.'01250'));
        $this->assertSame(['00012', '1.250'], [$lectura['plu'] ?? null, (string) ($lectura['valor'] ?? '')]);

        $precio = new CodigoBalanza('21', 4, 'precio');
        $lectura = $precio->leer(self::ean('21'.'0345'.'003050'));
        $this->assertSame(['0345', '30.50'], [$lectura['plu'] ?? null, (string) ($lectura['valor'] ?? '')]);
    }

    public function test_no_confunde_otros_codigos_con_una_etiqueta(): void
    {
        $balanza = new CodigoBalanza('20', 5, 'peso');
        $valido = self::ean('20'.'00012'.'01250');

        // Dígito de control equivocado, otro prefijo, un EAN de fábrica, peso cero.
        $this->assertNull($balanza->leer(substr($valido, 0, 12).((int) $valido[12] + 1) % 10));
        $this->assertNull($balanza->leer(self::ean('22'.'00012'.'01250')));
        $this->assertNull($balanza->leer('7750001000012'));
        $this->assertNull($balanza->leer(self::ean('20'.'00012'.'00000')));
        $this->assertNull($balanza->leer('20000120125'));
        $this->assertSame(['00012', '12'], CodigoBalanza::variantes('00012'));
    }

    /** Agrega el dígito de control EAN-13. */
    public static function ean(string $doce): string
    {
        $suma = 0;

        foreach (str_split($doce) as $indice => $digito) {
            $suma += (int) $digito * ($indice % 2 === 0 ? 1 : 3);
        }

        return $doce.((10 - $suma % 10) % 10);
    }
}
