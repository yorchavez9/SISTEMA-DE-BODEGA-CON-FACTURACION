<?php

namespace Tests\Unit\Rules;

use App\Rules\Ruc;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RucTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function casos(): array
    {
        return [
            'persona jurídica' => ['20100070970', true],
            'SUNAT' => ['20131312955', true],
            'dígito verificador errado' => ['20100070971', false],
            'prefijo inexistente' => ['30100070970', false],
            'corto' => ['2010007097', false],
            'salto de línea al final' => ["20100070970\n", false],
        ];
    }

    #[DataProvider('casos')]
    public function test_valida_el_ruc(string $ruc, bool $esperado): void
    {
        $this->assertSame($esperado, Ruc::esValido($ruc));
    }
}
