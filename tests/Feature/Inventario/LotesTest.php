<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Compras\Models\Compra;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class LotesTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    private Producto $yogur;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
        $this->yogur = $this->producto('Yogur', datos: ['controla_vencimiento' => true, 'precio_venta' => '3.00']);
    }

    public function test_sale_primero_lo_sin_fecha_y_luego_lo_que_vence_antes(): void
    {
        $this->entrar(5);
        $tarde = $this->entrar(10, 20, 'L-A');
        $pronto = $this->entrar(10, 5, 'L-B');

        $salida = app(RegistrarMovimiento::class)->salida($this->admin, $this->principal(), $this->yogur, Cantidad::de(8), 'Merma');

        $this->assertSame(['7.000', '10.000'], [$pronto->refresh()->cantidad, $tarde->refresh()->cantidad]);
        $this->assertSame([['vence_el' => today()->addDays(5)->toDateString(), 'codigo' => 'L-B', 'cantidad' => '3.000']], $salida->lotes);
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_dar_de_baja_un_lote_vencido_no_toca_el_resto(): void
    {
        $this->entrar(4);
        $lote = $this->entrar(6, 3);
        $this->travel(5)->days();

        $this->get('/vencimientos?ver=vencidos')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen.vencidos', 1)->where('resumen.valor_vencido', '12.00')->where('resumen.sin_fecha', 1)
            ->has('lotes.data', 1)->where('lotes.data.0.dias', -2)->etc());

        $this->post("/lotes/{$lote->id}/baja", ['cantidad' => '7', 'motivo' => 'Vencido'])->assertInertiaFlash('toast.message', 'De ese lote de Yogur quedan 6.000.');
        $this->post("/lotes/{$lote->id}/baja", ['cantidad' => '6', 'motivo' => 'Vencido'])->assertInertiaFlash('toast.type', 'success');

        $this->assertSame('0.000', $lote->refresh()->cantidad);
        $this->assertSame('4.000', $this->existencia($this->yogur, $this->principal())->cantidad);
        $this->get('/vencimientos?ver=todos')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('lotes.data', 0)->where('resumen.vencidos', 0)->etc());
    }

    public function test_la_compra_exige_la_fecha_y_al_anularla_se_retiran_sus_propios_lotes(): void
    {
        $proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA']);
        $compra = fn (array $linea, string $numero) => $this->post('/compras', [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => $proveedor->id, 'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => $numero,
            'fecha' => today()->toDateString(), 'condicion' => 'credito', 'vence_el' => today()->addDays(30)->toDateString(),
            'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
            'lineas' => [['producto_id' => $this->yogur->id, 'presentacion_id' => null, 'cantidad' => '12', 'importe' => '24', ...$linea]],
        ]);

        $compra([], '1')->assertSessionHasErrors(['lineas.0.vence_el' => 'Indica cuándo vence Yogur.']);
        $compra(['vence_el' => today()->toDateString()], '1')->assertSessionHasErrors(['lineas.0.vence_el' => 'Ya estaba vencido al comprarlo: revisa la fecha.']);

        $this->entrar(5, 3, 'VIEJO');
        $compra(['vence_el' => today()->addDays(60)->toDateString(), 'lote' => 'l2027'], '1')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lotes', ['codigo' => 'L2027', 'cantidad' => '12.000']);
        $this->assertDatabaseHas('compra_detalles', ['lote' => 'L2027']);

        // Sale lo que trajo esa compra, aunque otro lote venza antes.
        $this->post('/compras/'.Compra::query()->value('id').'/anular', ['motivo' => 'Devuelta'])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['5.000', '0.000'], Lote::query()->orderBy('id')->pluck('cantidad')->all());
    }

    public function test_la_devolucion_y_la_transferencia_conservan_las_fechas(): void
    {
        $this->entrar(10, 5, 'A');
        $this->entrar(10, 40, 'B');
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(50));

        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null, 'tipo_documento' => '00',
            'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '36.00',
            'lineas' => [['producto_id' => $this->yogur->id, 'presentacion_id' => null, 'cantidad' => '12', 'descuento' => '0']],
            'pagos' => [['metodo_pago_id' => $this->efectivo(), 'monto' => '36', 'referencia' => null]],
        ])->assertOk();
        $this->assertSame(['0.000', '8.000'], Lote::query()->orderBy('id')->pluck('cantidad')->all());

        $venta = Venta::query()->firstOrFail();
        $this->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Cambio', 'metodo_pago_id' => $this->efectivo(),
            'lineas' => [['detalle_id' => $venta->detalles()->value('id'), 'cantidad' => '11', 'reingresa' => true]],
        ])->assertInertiaFlash('toast.type', 'success');
        // Vuelven 10 del lote A y 1 del B, como salieron.
        $this->assertSame([['A', '10.000'], ['B', '1.000']], Lote::query()->where('movimiento_stock_id', MovimientoStock::query()->max('id'))->orderBy('id')->get()->map(fn (Lote $l) => [$l->codigo, $l->cantidad])->all());

        $norte = $this->sucursal();
        $this->post('/transferencias', ['sucursal_id' => $this->principal()->id, 'destino_id' => $norte->id, 'lineas' => [['producto_id' => $this->yogur->id, 'cantidad' => '15']]])
            ->assertInertiaFlash('toast.type', 'success');
        $this->put('/sucursal-activa', ['sucursal' => $norte->id]);
        $transferencia = Transferencia::query()->firstOrFail();
        $this->post("/transferencias/{$transferencia->id}/recibir", ['detalles' => [['id' => $transferencia->detalles()->value('id'), 'cantidad' => '15', 'motivo' => null]]])
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(
            [[today()->addDays(5)->toDateString(), 'A', '10.000'], [today()->addDays(40)->toDateString(), 'B', '5.000']],
            Lote::query()->where('sucursal_id', $norte->id)->orderBy('vence_el')->get()->map(fn (Lote $l) => [$l->vence_el->toDateString(), $l->codigo, $l->cantidad])->all(),
        );
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_al_dejar_de_controlar_se_cierran_los_lotes(): void
    {
        $this->entrar(5, 10);
        $this->put("/productos/{$this->yogur->id}", [
            'codigo_interno' => $this->yogur->codigo_interno, 'nombre' => 'Yogur', 'categoria_id' => '', 'marca' => '', 'unidad_id' => $this->yogur->unidad_id,
            'tip_afe_igv' => '10', 'afecto_icbper' => false, 'precio_venta' => '3', 'es_servicio' => false, 'controla_vencimiento' => false,
            'activo' => true, 'codigos' => [], 'presentaciones' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame('0.000', Lote::query()->value('cantidad'));
        $this->assertSame('5.000', $this->existencia($this->yogur, $this->principal())->cantidad);
        $this->actingAs(User::factory()->create())->get('/vencimientos')->assertForbidden();
    }

    private function entrar(int $cantidad, ?int $dias = null, ?string $codigo = null): ?Lote
    {
        $movimiento = app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->yogur, Cantidad::de($cantidad), '2', 'Ingreso', $dias === null ? null : today()->addDays($dias)->toDateString(), $codigo);

        return Lote::query()->where('movimiento_stock_id', $movimiento->id)->first();
    }

    private function efectivo(): int
    {
        return (int) MetodoPago::query()->where('nombre', 'Efectivo')->value('id');
    }
}
