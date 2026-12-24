<?php

namespace Tests\Feature\Caja;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Models\MovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Models\PagoProveedor;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class CajaTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $cajero;

    private User $admin;

    private Producto $producto;

    private SesionCaja $sesion;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->producto = $this->producto(); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->producto, Cantidad::de(50), '3', 'Inicial');
        $this->sesion = app(CajaService::class)->abrir($this->cajero, Caja::query()->firstOrFail(), Dinero::de(100));
        $this->actingAs($this->cajero);
    }

    public function test_el_esperado_cumple_la_formula_en_una_jornada_completa(): void
    {
        $cliente = Cliente::query()->create(['nombre' => 'Vecina', 'limite_credito' => '100']);
        $yape = ['metodo_pago_id' => $this->metodo('Yape'), 'monto' => '4', 'referencia' => '1'];

        $this->vender([$this->efectivo('20')]);                       // + 10.00
        $this->vender([$yape, $this->efectivo('6')]);                 // + 6.00, y 4.00 por Yape
        $this->vender([$this->efectivo('3')], $cliente);              // + 3.00, fía 7.00
        $this->post("/fiados/{$cliente->id}/abonos", ['monto' => '5', 'metodo_pago_id' => $this->metodo('Efectivo')]); // + 5.00
        $this->mover('ingreso', '30')->assertInertiaFlash('toast.type', 'success');
        $this->mover('egreso', '12.50')->assertInertiaFlash('toast.type', 'success');
        $venta = Venta::query()->orderBy('id')->firstOrFail();
        $this->actingAs($this->admin)->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Vencido', 'metodo_pago_id' => $this->metodo('Efectivo'),
            'lineas' => [['detalle_id' => $venta->detalles()->firstOrFail()->id, 'cantidad' => '1', 'reingresa' => true]],
        ])->assertInertiaFlash('toast.type', 'success');              // − 5.00

        // 100 + (10 + 6 + 3) + 5 + 30 − 12.50 − 5
        $this->actingAs($this->cajero)->cerrar(['100' => 1, '20' => 1, '10' => 1, '5' => 1, '1' => 1, '0.50' => 1])
            ->assertInertiaFlash('toast.message', 'Caja cerrada. El efectivo cuadra.');
        $this->sesion->refresh();
        $this->assertSame(['136.50', '136.50', '0.00'], [$this->sesion->efectivo_esperado, $this->sesion->efectivo_contado, $this->sesion->diferencia]);

        $this->get("/caja/{$this->sesion->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('totales.efectivo', [
                ['nombre' => 'Venta', 'monto' => '19.00'], ['nombre' => 'Abono de fiado', 'monto' => '5.00'],
                ['nombre' => 'Ingreso', 'monto' => '30.00'], ['nombre' => 'Egreso', 'monto' => '-12.50'], ['nombre' => 'Reembolso', 'monto' => '-5.00'],
            ])
            ->where('totales.otros', [['nombre' => 'Yape', 'monto' => '4.00']])
            ->where('sesion.arqueo.100', 1));
    }

    public function test_una_diferencia_exige_motivo_sin_revelar_el_monto(): void
    {
        $this->cerrar(['50' => 1])->assertSessionHasErrors('motivo');
        $this->assertStringNotContainsString('100', session('errors')->first('motivo'));
        $this->assertNull($this->sesion->refresh()->cerrada_at);
        $this->get("/caja/{$this->sesion->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('totales', null)->where('sesion.esperado', null));

        $this->cerrar(['50' => 1], 'Vuelto mal dado')->assertInertiaFlash('toast.message', 'Caja cerrada. Faltan S/ 50.00.');
        $this->assertSame(['-50.00', 'Vuelto mal dado'], [$this->sesion->refresh()->diferencia, $this->sesion->motivo_diferencia]);
    }

    public function test_con_la_caja_abierta_los_montos_no_revelan_lo_esperado_ni_se_adivina_cerrando(): void
    {
        $this->mover('ingreso', '25');

        $this->get("/caja/{$this->sesion->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('movimientos.data.0.monto', null));
        $this->actingAs($this->admin)->get("/caja/{$this->sesion->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('movimientos.data.0.monto', '25.00'));

        // Cada intento con un conteo que no cuadra queda registrado, y son pocos.
        $this->actingAs($this->cajero);

        foreach (range(1, 6) as $intento) {
            $this->cerrar(['100' => 1])->assertSessionHasErrors('motivo');
        }

        $this->cerrar(['100' => 1, '20' => 1, '5' => 1])->assertTooManyRequests();
        $this->assertNull($this->sesion->refresh()->cerrada_at);
        $this->assertSame(6, Auditoria::query()->where('accion', 'caja.cierre_rechazado')->count());
    }

    public function test_una_caja_cerrada_no_cambia_y_se_puede_volver_a_abrir(): void
    {
        $this->cerrar(['100' => 1]);
        $this->cerrar(['200' => 1], 'Otra vez')->assertInertiaFlash('toast.type', 'error');
        $this->mover('ingreso', '5')->assertInertiaFlash('toast.type', 'error');
        $this->vender([$this->efectivo('10')], esperado: 422);
        $this->assertSame('100.00', $this->sesion->refresh()->efectivo_contado);
        $this->assertDatabaseCount('movimientos_caja', 0);

        // Se empieza con lo contado al cerrar; con otro monto hay que explicar por qué.
        $this->get('/caja')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('cajas.0.al_cerrar', '100.00'));
        $this->post('/caja/abrir', ['caja_id' => $this->sesion->caja_id, 'monto_apertura' => '20'])->assertSessionHasErrors(['motivo' => 'Al cerrar se contaron S/ 100.00. Si empiezas con otro monto, explica por qué.']);
        $this->assertDatabaseCount('sesiones_caja', 1);
        $this->post('/caja/abrir', ['caja_id' => $this->sesion->caja_id, 'monto_apertura' => '20', 'motivo' => 'El dueño se llevó 80'])->assertInertiaFlash('toast.type', 'success');
        $this->assertDatabaseCount('sesiones_caja', 2);
        $this->assertSame('El dueño se llevó 80', Auditoria::query()->latest('id')->firstOrFail()->despues['motivo'] ?? null);
    }

    public function test_un_egreso_no_supera_el_efectivo_y_valida_el_conteo(): void
    {
        $this->actingAs($this->admin);
        $this->mover('egreso', '100.01')->assertInertiaFlash('toast.message', 'No hay suficiente efectivo en la caja.');
        $this->actingAs($this->cajero);
        $this->mover('venta', '5')->assertSessionHasErrors('tipo');
        $this->cerrar(['30' => 1])->assertSessionHasErrors('conteo.0.denominacion');
        $this->cerrar(['100' => -1])->assertSessionHasErrors('conteo.0.cantidad');
    }

    public function test_lo_que_se_consulta_en_otras_pantallas_no_agota_el_limite_del_cierre(): void
    {
        // La campana de alertas consulta seguido; antes compartía el contador con el cierre.
        foreach (range(1, 10) as $_) {
            $this->get('/alertas')->assertOk();
        }

        $this->cerrar(['100' => 1])->assertRedirect();
        $this->assertNotNull($this->sesion->refresh()->cerrada_at);
    }

    public function test_un_egreso_grande_lo_registra_quien_supervisa(): void
    {
        $this->mover('egreso', '50')->assertInertiaFlash('toast.type', 'success');
        $this->mover('egreso', '50.01')->assertSessionHasErrors(['monto' => 'Un egreso de más de S/ 50.00 lo registra el administrador o un supervisor desde esta caja.']);
        $this->mover('ingreso', '80')->assertInertiaFlash('toast.type', 'success');

        // El supervisor lo registra en la caja del cajero, y el tope es configurable.
        $this->actingAs($this->admin);
        $this->mover('egreso', '60')->assertInertiaFlash('toast.type', 'success');
        $this->put('/configuracion/descuentos', ['descuento_maximo' => '10', 'egreso_maximo' => '70'])->assertSessionHasNoErrors();
        $this->actingAs($this->cajero);
        $this->mover('egreso', '70')->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['-50.00', '-60.00', '-70.00'], MovimientoCaja::query()->where('monto', '<', 0)->orderBy('id')->pluck('monto')->all());

        // Otro cajero no toca una caja ajena.
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->mover('ingreso', '1')->assertForbidden();
    }

    public function test_solo_quien_supervisa_ve_y_cierra_cajas_ajenas(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->get('/caja')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('sesiones.data', 0)->where('propia', null)->has('cajas', 1));
        $this->get("/caja/{$this->sesion->id}")->assertForbidden();
        $this->cerrar(['100' => 1])->assertForbidden();
        $this->actingAs($this->usuarioConRol(RolBase::Vendedor))->get('/caja')->assertForbidden();

        $this->actingAs($this->admin);
        $this->get('/caja')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sesiones.data.0.esperado', '100.00'));
        $this->cerrar(['100' => 1])->assertRedirect("/caja/{$this->sesion->id}");
        $this->assertSame($this->admin->id, $this->sesion->refresh()->user_cierra_id);
    }

    public function test_pagar_a_un_proveedor_desde_la_caja_es_un_egreso_reversible(): void
    {
        $caja = app(CajaService::class)->abrir($this->admin, Caja::query()->create(['sucursal_id' => $this->principal()->id, 'nombre' => 'Caja 2'])->refresh(), Dinero::de(60));
        $efectivo = fn (): string => (string) app(CajaService::class)->efectivo($caja);
        $this->actingAs($this->admin);

        // Al contado y sin efectivo suficiente no se registra nada.
        $this->comprar(['condicion' => 'contado', 'metodo_pago_id' => $this->metodo('Efectivo'), 'desde_caja' => true], '60.01')->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('compras', 0);
        $this->comprar(['condicion' => 'contado', 'metodo_pago_id' => $this->metodo('Efectivo'), 'desde_caja' => true], '40')->assertSessionHasNoErrors();
        $this->assertSame('20.00', $efectivo());
        $this->post('/compras/'.Compra::query()->firstOrFail()->id.'/anular', ['motivo' => 'x'])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('60.00', $efectivo());

        // Al crédito, con un pago desde la caja y otro que no.
        $this->comprar(['condicion' => 'credito', 'vence_el' => today()->toDateString()], '50');
        $compra = Compra::query()->latest('id')->firstOrFail();
        $pagar = fn (array $datos) => $this->post("/compras/{$compra->id}/pagos", ['monto' => '20', 'metodo_pago_id' => $this->metodo('Efectivo'), ...$datos]);
        $pagar(['metodo_pago_id' => $this->metodo('Yape'), 'referencia' => '1', 'desde_caja' => true])->assertInertiaFlash('toast.message', 'De la caja solo puede salir efectivo.');
        $pagar(['desde_caja' => true])->assertInertiaFlash('toast.type', 'success');
        $pagar([])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('40.00', $efectivo());

        // Con la caja ya cerrada, el dinero vuelve a una nueva.
        $pago = PagoProveedor::query()->where('compra_id', $compra->id)->whereNotNull('sesion_caja_id')->firstOrFail();
        app(CajaService::class)->cerrar($this->admin, $caja, ['20' => 2], null);
        $this->post("/compras/pagos/{$pago->id}/anular")->assertInertiaFlash('toast.type', 'error');
        $caja = app(CajaService::class)->abrir($this->admin, $caja->caja, Dinero::cero(), 'Se depositó al banco');
        $this->post("/compras/pagos/{$pago->id}/anular")->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('20.00', (string) app(CajaService::class)->efectivo($caja));
    }

    /**
     * @param  array<string, int>  $conteo
     * @return TestResponse<Response>
     */
    private function cerrar(array $conteo, ?string $motivo = null): TestResponse
    {
        return $this->post("/caja/{$this->sesion->id}/cerrar", [
            'conteo' => array_map(fn (int|string $denominacion, int $cantidad): array => ['denominacion' => (string) $denominacion, 'cantidad' => $cantidad], array_keys($conteo), $conteo),
            'motivo' => $motivo,
        ]);
    }

    /** @return TestResponse<Response> */
    private function mover(string $tipo, string $monto): TestResponse
    {
        return $this->post("/caja/{$this->sesion->id}/movimientos", ['tipo' => $tipo, 'monto' => $monto, 'concepto' => 'Prueba']);
    }

    /** @return array<string, mixed> */
    private function efectivo(string $monto): array
    {
        return ['metodo_pago_id' => $this->metodo('Efectivo'), 'monto' => $monto, 'referencia' => null];
    }

    /**
     * Dos unidades por S/ 10.00.
     *
     * @param  list<array<string, mixed>>  $pagos
     */
    private function vender(array $pagos, ?Cliente $fiadoA = null, int $esperado = 200): void
    {
        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => $fiadoA?->id,
            'tipo_documento' => '00', 'credito' => $fiadoA !== null, 'vence_el' => $fiadoA ? today()->toDateString() : null, 'total' => '10',
            'lineas' => [['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => '2', 'descuento' => '0']],
            'pagos' => $pagos,
        ])->assertStatus($esperado);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return TestResponse<Response>
     */
    private function comprar(array $datos, string $importe): TestResponse
    {
        return $this->post('/compras', [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => Proveedor::query()->firstOrCreate(['nombre' => 'Puesto 5'])->id,
            'tipo_comprobante' => '00', 'fecha' => today()->toDateString(), 'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => false,
            'lineas' => [['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => '10', 'importe' => $importe]],
            ...$datos,
        ]);
    }

    private function metodo(string $nombre): int
    {
        return (int) MetodoPago::query()->where('nombre', $nombre)->value('id');
    }
}
