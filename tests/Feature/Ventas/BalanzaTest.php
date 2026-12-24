<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;
use Tests\Unit\Ventas\CodigoBalanzaTest;

class BalanzaTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    private User $cajero;

    private Producto $queso;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->queso = $this->producto('Queso fresco', 'KGM', ['precio_venta' => '24.00']);
        // En la balanza es el 00012; aquí se registró sin ceros.
        $this->queso->codigos()->create(['codigo' => '12']);
    }

    public function test_la_etiqueta_de_la_balanza_trae_el_producto_con_su_peso(): void
    {
        $etiqueta = CodigoBalanzaTest::ean('20'.'00012'.'01250');

        // Apagada, la etiqueta es un código desconocido más.
        $this->actingAs($this->cajero)->getJson("/vender/productos?texto={$etiqueta}")->assertOk()->assertJsonCount(0);

        $this->actingAs($this->admin)->put('/configuracion/balanza', ['activa' => true, 'prefijo' => '20', 'digitos_plu' => 5, 'valor' => 'peso'])
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Balanza guardada.');

        $this->actingAs($this->cajero)->getJson("/vender/productos?texto={$etiqueta}")->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id', $this->queso->id)
            ->assertJsonPath('0.exacto', true)->assertJsonPath('0.peso', '1.250')->assertJsonPath('0.presentacion_id', null);

        // Una búsqueda normal no trae peso.
        $this->getJson('/vender/productos?texto=Queso')->assertJsonPath('0.peso', null);
    }

    public function test_con_el_precio_calcula_el_peso_y_no_toma_productos_por_unidad(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/balanza', ['activa' => true, 'prefijo' => '21', 'digitos_plu' => 5, 'valor' => 'precio']);
        $unidades = $this->producto('Galletas', 'NIU');
        $unidades->codigos()->create(['codigo' => '00077']);

        // S/ 30.00 de queso a S/ 24.00 el kilo.
        $this->actingAs($this->cajero)->getJson('/vender/productos?texto='.CodigoBalanzaTest::ean('21'.'00012'.'03000'))
            ->assertJsonPath('0.id', $this->queso->id)->assertJsonPath('0.peso', '1.250');
        $this->getJson('/vender/productos?texto='.CodigoBalanzaTest::ean('21'.'00077'.'00500'))->assertJsonCount(0);
    }

    public function test_solo_quien_configura_cambia_la_balanza_y_con_datos_validos(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/balanza', ['activa' => true, 'prefijo' => '77', 'digitos_plu' => 8, 'valor' => 'otro'])
            ->assertSessionHasErrors(['prefijo', 'digitos_plu', 'valor']);

        $this->actingAs($this->cajero)->put('/configuracion/balanza', ['activa' => true, 'prefijo' => '20', 'digitos_plu' => 5, 'valor' => 'peso'])->assertForbidden();
        $this->assertDatabaseMissing('configuraciones', ['clave' => 'balanza']);
    }
}
