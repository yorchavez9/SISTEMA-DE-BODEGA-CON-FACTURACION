<?php

namespace Tests\Feature\Catalogo;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Code128;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class EtiquetasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $arroz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->arroz = $this->producto('Arroz', datos: ['codigo_interno' => 'P00001', 'precio_venta' => '4.50']);
    }

    public function test_code128_da_los_simbolos_y_el_control_de_la_norma(): void
    {
        // Inicio C, 12 34 56 78, control (105 + 12 + 2·34 + 3·56 + 4·78) mod 103 = 47 y fin.
        $this->assertSame([105, 12, 34, 56, 78, 47, 106], Code128::simbolos('12345678'));
        // P en B; 0000 en C; el 1 que sobra, de vuelta en B. Control: (104 + 48 + 2·99 + 5·100 + 6·17) mod 103 = 25.
        $this->assertSame([104, 48, 99, 0, 0, 100, 17, 25, 106], Code128::simbolos('P00001'));
        $this->assertSame(121, Code128::modulos('P00001'));

        $this->expectException(InvalidArgumentException::class);
        Code128::simbolos('Ñandú');
    }

    public function test_usa_el_codigo_de_fabrica_o_el_interno_y_repite_cada_etiqueta(): void
    {
        $azucar = $this->producto('Azúcar rubia', datos: ['precio_venta' => '3.20']);
        $azucar->codigos()->create(['codigo' => '7750001000012']);

        $this->getJson($this->ruta("{$this->arroz->id}x2,{$azucar->id}x3"))->assertOk()->assertExactJson(['etiquetas' => 5]);

        $html = $this->get($this->ruta("{$this->arroz->id}x2,{$azucar->id}x3"))->assertOk()->getContent();
        $this->assertSame(5, substr_count($html, 'class="etiqueta"'));
        $this->assertSame(2, substr_count($html, 'aria-label="Código P00001"'));
        $this->assertSame(3, substr_count($html, 'aria-label="Código 7750001000012"'));
        $this->assertStringContainsString('S/ 3.20', $html);
        $this->assertStringContainsString('size: 50mm 25mm', $html);

        $sinPrecio = $this->get($this->ruta("{$this->arroz->id}x1", precio: 0))->getContent();
        $this->assertStringNotContainsString('S/ 4.50', $sinPrecio);
    }

    public function test_la_presentacion_necesita_su_propio_codigo(): void
    {
        $caja = $this->arroz->presentaciones()->create(['nombre' => 'Caja x 12', 'factor' => '12', 'precio_venta' => '50', 'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id')]);

        $this->getJson($this->ruta("{$this->arroz->id}-{$caja->id}x1"))->assertUnprocessable()
            ->assertJsonValidationErrors(['lineas' => 'Caja x 12 de Arroz no tiene código de barras propio. Regístralo en el producto para poder etiquetarla.']);

        $this->arroz->codigos()->create(['codigo' => '17750001000019', 'presentacion_id' => $caja->id]);
        $html = $this->get($this->ruta("{$this->arroz->id}-{$caja->id}x1"))->getContent();
        $this->assertStringContainsString('Caja x 12', $html);
        $this->assertStringContainsString('S/ 50.00', $html);
    }

    public function test_avisa_antes_de_imprimir_lo_que_no_saldria_bien(): void
    {
        $largo = $this->producto('Fideo', datos: ['codigo_interno' => 'FIDEO-SPAGHETTI-500G-X']);
        $this->getJson($this->ruta("{$largo->id}x1", 'rollo-40x30'))->assertJsonValidationErrors(['lineas' => 'El código FIDEO-SPAGHETTI-500G-X de Fideo es muy largo para Rollo de 40 × 30 mm. Elige una etiqueta más ancha.']);

        $tilde = $this->producto('Café', datos: ['codigo_interno' => 'CAFÉ1']);
        $this->getJson($this->ruta("{$tilde->id}x1"))->assertJsonValidationErrors(['lineas' => 'El código CAFÉ1 de Café tiene tildes o signos que no van en un código de barras.']);

        $servicio = $this->producto('Recarga', datos: ['es_servicio' => true]);
        $this->getJson($this->ruta("{$servicio->id}x1"))->assertJsonValidationErrors(['lineas' => 'Uno de los productos ya no existe o es un servicio.']);

        $this->getJson($this->ruta("{$this->arroz->id}x1001"))->assertJsonValidationErrors(['lineas' => 'Se imprimen de 1 a 1000 etiquetas a la vez.']);
        $this->getJson($this->ruta('1;DROP'))->assertJsonValidationErrors('lineas');
        $this->getJson($this->ruta("{$this->arroz->id}x1", 'a3'))->assertJsonValidationErrors('formato');
    }

    public function test_hoja_a4_y_permiso(): void
    {
        $html = $this->get($this->ruta("{$this->arroz->id}x30", 'a4-3x8'))->getContent();
        $this->assertStringContainsString('size: A4', $html);
        $this->assertSame(30, substr_count($html, 'class="etiqueta"'));

        $this->actingAs(User::factory()->create())->get($this->ruta("{$this->arroz->id}x1"))->assertForbidden();
    }

    private function ruta(string $lineas, string $formato = 'rollo-50x25', int $precio = 1): string
    {
        return '/productos/etiquetas?'.http_build_query(['lineas' => $lineas, 'formato' => $formato, 'precio' => $precio]);
    }
}
