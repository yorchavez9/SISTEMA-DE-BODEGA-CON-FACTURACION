<?php

namespace Tests\Feature\Inventario;

use App\Modules\Inventario\Models\MovimientoStock;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class StockTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_las_entradas_recalculan_el_costo_promedio_y_las_salidas_lo_conservan(): void
    {
        $producto = $this->producto();

        $this->mover($producto->id, ['tipo' => 'entrada', 'cantidad' => '10', 'costo' => '2'])->assertInertiaFlash('toast.type', 'success');
        $this->mover($producto->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '3.50']);
        $this->mover($producto->id, ['tipo' => 'salida', 'cantidad' => '4']);

        $existencia = $this->existencia($producto, $this->principal());
        $this->assertSame('11.000', $existencia->cantidad);
        $this->assertSame('2.500000', $existencia->costo_promedio);

        $ultimo = MovimientoStock::query()->latest('id')->firstOrFail();
        $this->assertSame(['-4.000', '2.500000', '11.000'], [$ultimo->cantidad, $ultimo->costo_unitario, $ultimo->saldo_cantidad]);
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_el_stock_nunca_queda_negativo(): void
    {
        $producto = $this->producto();

        $this->mover($producto->id, ['tipo' => 'salida', 'cantidad' => '1'])->assertInertiaFlash('toast.type', 'error');
        $this->mover($producto->id, ['tipo' => 'entrada', 'cantidad' => '30', 'costo' => '1']);
        $this->mover($producto->id, ['tipo' => 'salida', 'cantidad' => '31'])
            ->assertInertiaFlash('toast.message', 'No alcanza el stock de Arroz. Quedan 30.');
        $this->mover($producto->id, ['tipo' => 'salida', 'cantidad' => '30'])->assertInertiaFlash('toast.type', 'success');

        $this->assertSame('0.000', $this->existencia($producto, $this->principal())->cantidad);
        $this->expectException(QueryException::class);
        DB::table('existencias')->update(['cantidad' => -1]);
    }

    public function test_un_ajuste_deja_el_stock_contado_y_se_rechaza_si_cambio_mientras_tanto(): void
    {
        $producto = $this->producto();
        $this->mover($producto->id, ['tipo' => 'entrada', 'cantidad' => '10', 'costo' => '1']);

        $this->mover($producto->id, ['tipo' => 'ajuste', 'cantidad' => '7', 'esperada' => '9'])->assertInertiaFlash('toast.type', 'error');
        $this->mover($producto->id, ['tipo' => 'ajuste', 'cantidad' => '7', 'esperada' => '10', 'motivo' => ''])->assertSessionHasErrors('motivo');
        $this->mover($producto->id, ['tipo' => 'ajuste', 'cantidad' => '10', 'esperada' => '10'])->assertInertiaFlash('toast.type', 'error');
        $this->mover($producto->id, ['tipo' => 'ajuste', 'cantidad' => '7', 'esperada' => '10'])->assertInertiaFlash('toast.type', 'success');

        $this->assertSame('7.000', $this->existencia($producto, $this->principal())->cantidad);
        $this->assertDatabaseHas('movimientos_stock', ['tipo' => 'ajuste', 'cantidad' => '-3.000']);
    }

    public function test_solo_las_unidades_a_granel_admiten_decimales_y_los_servicios_no_llevan_stock(): void
    {
        $entrada = ['tipo' => 'entrada', 'cantidad' => '0.350', 'costo' => '1'];
        $queso = $this->producto('Queso', 'KGM');

        $this->mover($this->producto('Gaseosa')->id, $entrada)->assertInertiaFlash('toast.type', 'error');
        $this->mover($queso->id, $entrada)->assertInertiaFlash('toast.type', 'success');
        $this->mover($queso->id, [...$entrada, 'cantidad' => '0.3505'])->assertSessionHasErrors('cantidad');
        $this->mover($this->producto('Reparto', 'ZZ', ['es_servicio' => true])->id, [...$entrada, 'cantidad' => '1'])->assertInertiaFlash('toast.type', 'error');
    }

    public function test_un_formulario_de_otra_sucursal_no_mueve_stock(): void
    {
        $this->mover($this->producto()->id, ['tipo' => 'entrada', 'cantidad' => '1', 'costo' => '1', 'sucursal_id' => $this->sucursal()->id])
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertDatabaseCount('movimientos_stock', 0);
    }

    public function test_avisa_del_stock_bajo_y_agotado_de_la_sucursal_activa(): void
    {
        [$arroz, $leche] = [$this->producto('Arroz'), $this->producto('Leche')];
        $this->producto('Pan');
        $limites = ['sucursal_id' => $this->principal()->id, 'stock_minimo' => '5', 'stock_maximo' => '4'];

        $this->put("/inventario/{$arroz->id}/limites", $limites)->assertSessionHasErrors('stock_maximo');
        $this->put("/inventario/{$arroz->id}/limites", [...$limites, 'stock_maximo' => ''])->assertSessionHasNoErrors();
        $this->mover($arroz->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '2']);
        $this->mover($leche->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '1.111']);

        $this->get('/inventario?stock=bajo')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen', ['bajos' => 1, 'agotados' => 1, 'valor' => '15.56'])
            ->has('existencias.data', 1)->where('existencias.data.0.nivel', 'bajo'));
        $this->get('/inventario?stock=agotado')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->has('existencias.data', 1)->where('existencias.data.0.nombre', 'Pan'));
    }

    public function test_la_tabla_ordena_solo_por_columnas_permitidas_y_el_costo_solo_con_permiso(): void
    {
        [$arroz, $leche] = [$this->producto('Arroz'), $this->producto('Leche')];
        $this->producto('Pan');
        $this->mover($arroz->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '1']);
        $this->mover($leche->id, ['tipo' => 'entrada', 'cantidad' => '8', 'costo' => '2']);
        $nombres = fn (string $consulta, array $esperados) => $this->get("/inventario{$consulta}")
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->where('existencias.data', fn ($filas) => collect($filas)->pluck('nombre')->all() === $esperados));

        $nombres('', ['Arroz', 'Leche', 'Pan']);
        $nombres('?orden=-cantidad', ['Leche', 'Arroz', 'Pan']);
        $nombres('?orden=-costo', ['Leche', 'Arroz', 'Pan']);
        // Lo que no está en la lista no llega a la consulta.
        $nombres('?orden=-productos.id', ['Arroz', 'Leche', 'Pan']);

        // Ordenar por costo diría cuál cuesta más a quien no puede verlo.
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $nombres('?orden=-costo', ['Arroz', 'Leche', 'Pan']);
        $nombres('?orden=-cantidad', ['Leche', 'Arroz', 'Pan']);
    }

    public function test_quien_no_ve_costos_no_los_recibe(): void
    {
        $producto = $this->producto();
        $this->mover($producto->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '2']);

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->get('/inventario')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen.valor', null)->where('existencias.data.0.costo', null)->where('existencias.data.0.valor', null));
        $this->get("/inventario/{$producto->id}/kardex")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->has('movimientos.data', 1)->where('movimientos.data.0.costo_unitario', null)->where('movimientos.data.0.saldo_costo', null));

        $this->mover($producto->id, ['tipo' => 'salida', 'cantidad' => '1'])->assertForbidden();
        $this->get('/transferencias')->assertForbidden();
        $this->post('/productos')->assertForbidden();
        $this->actingAs($this->usuarioConPermisos(Permiso::ActividadVer))->get('/inventario')->assertForbidden();
    }

    public function test_el_kardex_no_se_altera_y_un_descuadre_se_detecta(): void
    {
        $this->mover($this->producto()->id, ['tipo' => 'entrada', 'cantidad' => '5', 'costo' => '2']);

        DB::table('existencias')->update(['cantidad' => 6]);
        $this->artisan('inventario:verificar')->assertFailed();

        $this->expectException(LogicException::class);
        MovimientoStock::query()->firstOrFail()->delete();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return TestResponse<Response>
     */
    private function mover(int $producto, array $datos): TestResponse
    {
        return $this->post("/inventario/{$producto}/movimientos", ['sucursal_id' => $this->principal()->id, 'motivo' => 'Prueba', ...$datos]);
    }
}
