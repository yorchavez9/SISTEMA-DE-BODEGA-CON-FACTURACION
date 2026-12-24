<?php

namespace Tests\Feature\Compras;

use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Models\PagoProveedor;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ComprasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $producto;

    private Presentacion $caja;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->producto = $this->producto('Aceite');
        $this->caja = $this->producto->presentaciones()->create([
            'nombre' => 'Caja x 12', 'factor' => '12', 'precio_venta' => '100',
            'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id'),
        ]);
        $this->proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA']);
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_dos_cajas_de_doce_suman_24_unidades_y_recalculan_el_costo(): void
    {
        app(RegistrarMovimiento::class)->entrada($this->usuarioConRol(RolBase::Administrador), $this->principal(), $this->producto, Cantidad::de(24), '3', 'Inicial');

        $this->post('/compras', $this->datos())->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

        // 24 a S/ 3 y 24 a S/ 5 (S/ 141.60 con IGV, que se recupera como crédito fiscal).
        $existencia = $this->existencia($this->producto, $this->principal());
        $this->assertSame(['48.000', '4.000000'], [$existencia->cantidad, $existencia->costo_promedio]);

        $compra = Compra::query()->firstOrFail();
        $this->assertSame(['120.00', '21.60', '141.60', '141.60'], [$compra->subtotal, $compra->impuestos, $compra->total, $compra->saldo]);
        $this->assertDatabaseHas('movimientos_stock', ['tipo' => 'compra', 'cantidad' => '24.000', 'origen_tipo' => 'compra', 'origen_id' => $compra->id]);
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_el_igv_es_costo_con_boleta_o_en_nuevo_rus_aunque_se_pida_credito(): void
    {
        $this->post('/compras', $this->datos(['tipo_comprobante' => '03', 'serie' => 'B001']))->assertSessionHasNoErrors();
        $this->assertSame('5.900000', $this->existencia($this->producto, $this->principal())->costo_promedio);

        Empresa::principal()->update(['regimen' => Regimen::NuevoRus]);
        $this->post('/compras', $this->datos())->assertSessionHasNoErrors();
        $this->assertSame('5.900000', $this->existencia($this->producto, $this->principal())->costo_promedio);
        $this->assertSame(0, Compra::query()->where('credito_fiscal', true)->count());
    }

    public function test_un_documento_no_se_repite_salvo_que_se_haya_anulado(): void
    {
        $this->post('/compras', $this->datos(['numero' => '00000123']))->assertSessionHasNoErrors();
        $this->post('/compras', $this->datos(['numero' => '123', 'serie' => 'f001']))->assertSessionHasErrors('numero');
        $this->post('/compras', $this->datos(['numero' => '123', 'serie' => 'F002']))->assertSessionHasNoErrors();

        $primera = Compra::query()->firstOrFail();
        $this->post("/compras/{$primera->id}/anular", ['motivo' => 'Mal escrita'])->assertInertiaFlash('toast.type', 'success');
        $this->post('/compras', $this->datos(['numero' => '123']))->assertSessionHasNoErrors();

        // Sin comprobante no hay número que comparar: un doble clic se frena, otra compra igual luego no.
        $sinDocumento = $this->datos(['tipo_comprobante' => '00', 'serie' => '', 'numero' => '']);
        $this->post('/compras', $sinDocumento)->assertSessionHasNoErrors();
        $this->post('/compras', $sinDocumento)->assertInertiaFlash('toast.type', 'warning');
        $this->assertSame(4, Compra::query()->count());
        $this->travel(11)->seconds();
        $this->post('/compras', $sinDocumento)->assertSessionHasNoErrors();

        $this->assertSame(5, Compra::query()->count());
    }

    public function test_anular_retira_la_mercaderia_a_su_costo_y_exige_stock(): void
    {
        $usuario = $this->usuarioConRol(RolBase::Administrador);
        $movimientos = app(RegistrarMovimiento::class);
        $movimientos->entrada($usuario, $this->principal(), $this->producto, Cantidad::de(24), '3', 'Inicial');
        $this->post('/compras', $this->datos());
        $compra = Compra::query()->firstOrFail();

        $movimientos->salida($usuario, $this->principal(), $this->producto, Cantidad::de(30), 'Venta');
        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'Devuelta'])->assertInertiaFlash('toast.type', 'error');
        $this->assertTrue($compra->refresh()->vigente);

        $movimientos->entrada($usuario, $this->principal(), $this->producto, Cantidad::de(30), '4', 'Repone');
        $this->post("/compras/{$compra->id}/anular", ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'Devuelta'])->assertInertiaFlash('toast.type', 'success');
        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'Devuelta'])->assertInertiaFlash('toast.type', 'error');

        $existencia = $this->existencia($this->producto, $this->principal());
        $this->assertSame(['24.000', '3.000000'], [$existencia->cantidad, $existencia->costo_promedio]);
        $this->assertSame('0.00', $compra->refresh()->saldo);
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_los_pagos_reducen_la_deuda_y_no_la_superan(): void
    {
        $this->post('/compras', $this->datos());
        $compra = Compra::query()->firstOrFail();
        $efectivo = $this->metodo('Efectivo');
        $pagar = fn (string $monto, int $metodo, string $referencia = '') => $this->post("/compras/{$compra->id}/pagos", ['monto' => $monto, 'metodo_pago_id' => $metodo, 'referencia' => $referencia]);

        $pagar('141.61', $efectivo)->assertInertiaFlash('toast.type', 'error');
        $pagar('0', $efectivo)->assertSessionHasErrors('monto');
        $pagar('10', $this->metodo('Yape'))->assertSessionHasErrors('referencia');
        $pagar('100', $this->metodo('Yape'), '123')->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('41.60', $compra->refresh()->saldo);

        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'x'])->assertInertiaFlash('toast.message', 'Esta compra tiene pagos. Anúlalos primero.');

        $pago = PagoProveedor::query()->firstOrFail();
        $this->post("/compras/pagos/{$pago->id}/anular")->assertInertiaFlash('toast.type', 'success');
        $this->post("/compras/pagos/{$pago->id}/anular")->assertInertiaFlash('toast.type', 'error');
        $this->assertSame('141.60', $compra->refresh()->saldo);
    }

    public function test_al_contado_nace_pagada_y_su_pago_se_anula_con_ella(): void
    {
        $contado = ['condicion' => 'contado', 'vence_el' => ''];
        $this->post('/compras', $this->datos($contado))->assertSessionHasErrors('metodo_pago_id');
        $this->post('/compras', $this->datos([...$contado, 'metodo_pago_id' => $this->metodo('Efectivo')]))->assertSessionHasNoErrors();

        $compra = Compra::query()->firstOrFail();
        $this->assertSame('0.00', $compra->saldo);
        $this->assertSame('141.60', $compra->pagos()->firstOrFail()->monto);

        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'Devuelta'])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('0.00', $compra->refresh()->saldo);
        $this->assertNotNull($compra->pagos()->firstOrFail()->anulado_at);
    }

    public function test_valida_proveedor_fechas_y_lineas(): void
    {
        $vecino = Proveedor::query()->create(['nombre' => 'Puesto 5']);
        $linea = ['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => '1', 'importe' => '5'];

        $this->post('/compras', $this->datos(['proveedor_id' => $vecino->id]))->assertSessionHasErrors('proveedor_id');
        $this->post('/compras', $this->datos(['fecha' => today()->addDay()->toDateString()]))->assertSessionHasErrors('fecha');
        $this->post('/compras', $this->datos(['vence_el' => '2020-01-01']))->assertSessionHasErrors('vence_el');
        $this->post('/compras', $this->datos(['lineas' => []]))->assertSessionHasErrors('lineas');
        $this->post('/compras', $this->datos(['lineas' => [[...$linea, 'importe' => '0']]]))->assertSessionHasErrors('lineas');
        $this->post('/compras', $this->datos(['lineas' => [[...$linea, 'cantidad' => '0.5']]]))->assertSessionHasErrors('lineas.0.cantidad');
        $this->post('/compras', $this->datos(['lineas' => [[...$linea, 'presentacion_id' => 99999]]]))->assertSessionHasErrors('lineas.0.presentacion_id');
        $this->post('/compras', $this->datos(['sucursal_id' => $this->sucursal()->id]))->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('compras', 0);
        $this->assertDatabaseCount('movimientos_stock', 0);
    }

    public function test_una_busqueda_simultanea_no_se_lleva_los_errores_ni_los_avisos(): void
    {
        $this->from('/compras')->post('/compras', $this->datos(['lineas' => []]))->assertRedirect('/compras');
        $this->getJson('/productos/buscar?texto=aceite')->assertOk();
        $this->get('/compras')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('errors.lineas'));
        $this->get('/compras')->assertInertia(fn (AssertableInertia $pagina) => $pagina->missing('errors.lineas'));

        $this->post('/compras', $this->datos(['sucursal_id' => 0]));
        $this->getJson('/productos/buscar?texto=aceite')->assertOk();
        $this->get('/compras')->assertInertia(fn (AssertableInertia $pagina) => $pagina->hasFlash('toast.type', 'error'));
    }

    public function test_cada_sucursal_ve_y_opera_solo_sus_compras(): void
    {
        $this->post('/compras', $this->datos());
        $compra = Compra::query()->firstOrFail();
        $this->get('/compras?filtro=por-pagar&buscar=mayorista')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen', ['deuda' => '141.60', 'vencido' => '0.00'])
            ->has('compras.data', 1)->where('compras.data.0.documento', 'Factura F001-123')->where('compras.data.0.estado', 'pendiente'));

        $this->travel(40)->days();
        $this->get('/compras?filtro=vencidas')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('resumen.vencido', '141.60')->where('compras.data.0.estado', 'vencida'));

        $this->put('/sucursal-activa', ['sucursal' => $this->sucursal()->id]);
        $this->get('/compras')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('compras.data', 0)->where('resumen.deuda', '0.00'));
        $this->post("/compras/{$compra->id}/anular", ['motivo' => 'x'])->assertForbidden();
        $this->post("/compras/{$compra->id}/pagos", [])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => $this->proveedor->id,
            'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => '123', 'fecha' => today()->toDateString(),
            'condicion' => 'credito', 'vence_el' => today()->addDays(30)->toDateString(),
            'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
            'lineas' => [['producto_id' => $this->producto->id, 'presentacion_id' => $this->caja->id, 'cantidad' => '2', 'importe' => '141.60']],
            ...$cambios,
        ];
    }

    private function metodo(string $nombre): int
    {
        return (int) MetodoPago::query()->where('nombre', $nombre)->value('id');
    }
}
