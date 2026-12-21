<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Conteo;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ConteoTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    private Producto $arroz;

    private Producto $azucar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
        $abarrotes = Categoria::query()->create(['nombre' => 'Abarrotes']);
        $this->arroz = $this->producto('Arroz', datos: ['categoria_id' => $abarrotes->id]);
        $this->azucar = $this->producto('Azúcar', 'KGM', ['categoria_id' => Categoria::query()->create(['nombre' => 'Dulces', 'parent_id' => $abarrotes->id])->id]);
        $this->producto('Recarga', datos: ['es_servicio' => true]);
        $this->producto('Jabón');
        $entrada = app(RegistrarMovimiento::class);
        $entrada->entrada($this->admin, $this->principal(), $this->arroz, Cantidad::de(20), '3', 'Inicial');
        $entrada->entrada($this->admin, $this->principal(), $this->azucar, Cantidad::de('10.5'), '2', 'Inicial');
    }

    public function test_ajusta_solo_la_diferencia_aunque_se_venda_mientras_se_cuenta(): void
    {
        $conteo = $this->abrir();
        $this->anotar($conteo, $this->arroz, '18')->assertOk()->assertJson(['esperada' => '20.000', 'diferencia' => '-2.000']);
        $this->anotar($conteo, $this->azucar, '11.250')->assertJson(['diferencia' => '0.750']);

        // Se venden 5 después de contar: no son faltante.
        app(RegistrarMovimiento::class)->salida($this->admin, $this->principal(), $this->arroz, Cantidad::de(5), 'Venta');

        $this->get("/conteos/{$conteo->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen.total', 3)->where('resumen.contados', 2)->where('resumen.diferencias', 2)
            ->where('resumen.faltante', '-6.00')->where('resumen.sobrante', '1.50')->etc());

        $this->post("/conteos/{$conteo->id}/aplicar")->assertInertiaFlash('toast.message', 'Conteo aplicado. Se ajustaron 2 productos.');
        $this->assertSame('13.000', $this->existencia($this->arroz, $this->principal())->cantidad);
        $this->assertSame('11.250', $this->existencia($this->azucar, $this->principal())->cantidad);
        $this->assertDatabaseHas('movimientos_stock', ['producto_id' => $this->arroz->id, 'tipo' => 'ajuste', 'cantidad' => '-2.000', 'origen_tipo' => 'conteo', 'motivo' => "Conteo N.º {$conteo->id}"]);
        $this->artisan('inventario:verificar')->assertSuccessful();

        // Ya aplicado no se toca ni se aplica dos veces.
        $this->anotar($conteo, $this->arroz, '1')->assertUnprocessable();
        $this->post("/conteos/{$conteo->id}/aplicar")->assertInertiaFlash('toast.type', 'error');
        $this->assertSame('13.000', $this->existencia($this->arroz, $this->principal())->cantidad);
    }

    public function test_un_conteo_por_categoria_y_uno_a_la_vez(): void
    {
        $conteo = $this->abrir(Categoria::query()->where('nombre', 'Abarrotes')->value('id'));
        $this->get("/conteos/{$conteo->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('resumen.total', 2)->etc());
        $this->anotar($conteo, Producto::query()->where('nombre', 'Jabón')->firstOrFail(), '3')->assertUnprocessable()->assertJsonPath('message', 'Jabón no entra en este conteo.');
        $this->anotar($conteo, $this->arroz, '20.5')->assertUnprocessable()->assertJsonPath('message', 'Arroz se cuenta en unidades enteras.');

        $this->post('/conteos', ['sucursal_id' => $this->principal()->id])->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(1, Conteo::query()->count());
    }

    public function test_borrar_lo_contado_o_cancelar_no_cambia_el_stock(): void
    {
        $conteo = $this->abrir();
        $this->anotar($conteo, $this->arroz, '3');
        $this->anotar($conteo, $this->arroz, null)->assertJson(['contada' => null]);
        $this->assertDatabaseCount('conteo_detalles', 0);

        $this->anotar($conteo, $this->arroz, '3');
        $this->post("/conteos/{$conteo->id}/cancelar")->assertRedirect('/conteos');
        $this->assertSame('20.000', $this->existencia($this->arroz, $this->principal())->cantidad);
        $this->abrir();
    }

    public function test_si_ya_no_alcanza_el_stock_pide_volver_a_contar(): void
    {
        $conteo = $this->abrir();
        $this->anotar($conteo, $this->arroz, '2');
        app(RegistrarMovimiento::class)->salida($this->admin, $this->principal(), $this->arroz, Cantidad::de(19), 'Venta');

        $this->post("/conteos/{$conteo->id}/aplicar")->assertInertiaFlash('toast.message', 'No alcanza el stock de Arroz. Quedan 1. Se vendió después de contarlo: vuelve a contarlo.');
        $this->assertSame('1.000', $this->existencia($this->arroz, $this->principal())->cantidad);
    }

    public function test_cada_sucursal_ve_sus_conteos_y_el_cajero_no_cuenta(): void
    {
        $conteo = $this->abrir();
        $otra = $this->sucursal();
        $this->admin->sucursales()->attach($otra->id);
        $this->put('/sucursal-activa', ['sucursal' => $otra->id]);
        $this->get("/conteos/{$conteo->id}")->assertNotFound();

        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->get('/conteos')->assertForbidden();
    }

    private function abrir(?int $categoria = null): Conteo
    {
        $this->post('/conteos', ['sucursal_id' => $this->principal()->id, 'categoria_id' => $categoria])->assertRedirect();

        return Conteo::query()->latest('id')->firstOrFail();
    }

    private function anotar(Conteo $conteo, Producto $producto, ?string $contada): TestResponse
    {
        return $this->putJson("/conteos/{$conteo->id}/lineas", ['producto_id' => $producto->id, 'contada' => $contada]);
    }
}
