<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Models\MovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\Abono;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Models\VentaEnEspera;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class VentasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $producto;

    private User $cajero;

    private User $admin;

    private SesionCaja $sesion;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->producto = $this->producto('Aceite'); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->producto, Cantidad::de(30), '3', 'Inicial');
        $this->sesion = app(CajaService::class)->abrir($this->cajero, Caja::query()->firstOrFail(), Dinero::de(50));
        $this->actingAs($this->cajero);
    }

    public function test_una_venta_descuenta_stock_y_entra_a_la_caja(): void
    {
        $this->vender()->assertOk()->assertJson(['total' => '10.00', 'vuelto' => '10.00', 'repetida' => false]);

        $venta = Venta::query()->firstOrFail();
        $this->assertSame(['8.47', '1.53', '10.00', '0.00'], [$venta->subtotal, $venta->impuestos, $venta->total, $venta->saldo]);
        $this->assertSame('3.000000', $venta->detalles()->firstOrFail()->costo_unitario);
        $this->assertSame('28.000', $this->existencia($this->producto, $this->principal())->cantidad);
        $this->assertSame('60.00', $this->efectivo());
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_repetir_el_envio_no_cobra_dos_veces(): void
    {
        $datos = $this->datos();
        $primera = $this->postJson('/ventas', $datos)->assertOk()->json('id');
        // Aunque el carrito haya cambiado, ese cobro ya se hizo.
        $this->postJson('/ventas', [...$datos, 'total' => '99'])->assertOk()->assertJson(['id' => $primera, 'repetida' => true]);

        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame('60.00', $this->efectivo());
    }

    public function test_vende_presentaciones_y_nunca_mas_que_el_stock(): void
    {
        $caja = $this->producto->presentaciones()->create(['nombre' => 'Caja x 12', 'factor' => '12', 'precio_venta' => '55', 'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id')]);
        $linea = ['presentacion_id' => $caja->id];

        $this->vender([$this->linea('2', $linea)], ['total' => '110', 'pagos' => [$this->pago('110')]])->assertOk();
        $this->assertSame('6.000', $this->existencia($this->producto, $this->principal())->cantidad);

        $this->rechaza('No alcanza el stock de Aceite. Quedan 6.', [$this->linea('1', $linea)], ['total' => '55', 'pagos' => [$this->pago('55')]]);
        // La suma de dos líneas tampoco puede pasarse.
        $this->rechaza('No alcanza el stock', [$this->linea('4'), $this->linea('3')], ['total' => '35', 'pagos' => [$this->pago('35')]]);
        $this->rechaza('enteras', [$this->linea('0.5', $linea)], ['total' => '27.50']);
        $this->rechaza('enteras', [$this->linea('0.5')], ['total' => '2.50']);
        $this->assertDatabaseCount('ventas', 1);
    }

    public function test_un_servicio_se_vende_sin_stock(): void
    {
        $servicio = $this->producto('Recarga', datos: ['es_servicio' => true]);
        $this->vender([['producto_id' => $servicio->id, 'presentacion_id' => null, 'cantidad' => '2', 'descuento' => '0']])->assertOk();
        $this->assertDatabaseMissing('movimientos_stock', ['producto_id' => $servicio->id]);
    }

    public function test_exige_caja_abierta_regimen_y_precio_vigente(): void
    {
        $this->producto->update(['precio_venta' => '6']);
        $this->rechaza('Los precios cambiaron: el total ahora es S/ 12.00');
        $this->producto->update(['precio_venta' => '5']);

        Empresa::principal()->update(['regimen' => null]);
        $this->rechaza('régimen');
        Empresa::principal()->update(['regimen' => Regimen::Mype]);

        $this->sesion->forceFill(['cerrada_at' => now()])->save();
        $this->rechaza('Abre tu caja');
        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_reglas_de_boleta_y_factura(): void
    {
        ApiSunatFalsa::activar();
        ApiSunatFalsa::series($this->principal());
        $empresa = Cliente::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'CLIENTE SA']);
        $factura = ['tipo_documento' => '01'];
        $this->rechaza('RUC', cambios: $factura);
        $this->vender(cambios: [...$factura, 'cliente_id' => $empresa->id])->assertOk()->assertJson(['comprobante' => ['nombre' => 'Factura F001-00000001']]);

        $boleta = ['tipo_documento' => '03'];
        $this->vender(cambios: $boleta)->assertJsonValidationErrorFor('modo_envio');
        $this->vender(cambios: [...$boleta, 'modo_envio' => 'resumen'])->assertOk();
        $this->assertDatabaseHas('ventas', ['tipo_documento' => '03', 'modo_envio' => 'resumen']);

        $caro = $this->producto('Licor', datos: ['precio_venta' => '700', 'es_servicio' => true]);
        $lineas = [['producto_id' => $caro->id, 'presentacion_id' => null, 'cantidad' => '1', 'descuento' => '0']];
        $cambios = [...$boleta, 'modo_envio' => 'individual', 'total' => '700', 'pagos' => [$this->pago('700')]];
        $this->rechaza('necesita un cliente con documento', $lineas, $cambios);
        $this->vender($lineas, [...$cambios, 'cliente_id' => $empresa->id])->assertOk();

        Empresa::principal()->update(['regimen' => Regimen::NuevoRus, 'igv_tasa' => '0.00']);
        $this->rechaza('Nuevo RUS', cambios: [...$factura, 'cliente_id' => $empresa->id]);
        $this->vender()->assertOk();
        $this->assertSame('0.00', Venta::query()->latest('id')->firstOrFail()->impuestos);
    }

    public function test_el_descuento_respeta_permiso_y_tope(): void
    {
        $this->vender([$this->linea('2', ['descuento' => '1'])], ['total' => '9'])->assertOk();
        $this->assertDatabaseHas('ventas', ['descuento' => '1.00', 'total' => '9.00']);
        $this->rechaza('supera el 10 % permitido: máximo S/ 1.00', [$this->linea('2', ['descuento' => '1.01'])], ['total' => '8.99']);

        $this->cajero->roles()->firstOrFail()->revokePermissionTo('ventas.descontar');
        $this->actingAs($this->cajero->fresh() ?? $this->cajero);
        $this->rechaza('No tienes permiso para dar descuentos', [$this->linea('2', ['descuento' => '1'])], ['total' => '9']);
    }

    public function test_pago_mixto_y_numero_de_operacion(): void
    {
        $yape = $this->metodo('Yape');
        $this->rechaza('número de operación de Yape', cambios: ['pagos' => [$this->pago('10', $yape)]]);
        $this->vender(cambios: ['pagos' => [[...$this->pago('4', $yape), 'referencia' => '123'], $this->pago('10')]])->assertOk()->assertJson(['vuelto' => '4.00']);
        $this->assertSame('56.00', $this->efectivo());
        $this->assertSame('60.00', (string) Dinero::de($this->sesion->monto_apertura)->sumar(Dinero::de((string) MovimientoCaja::query()->sum('monto'))));
    }

    public function test_el_fiado_respeta_el_limite_y_se_paga_por_partes(): void
    {
        $cliente = $this->clienteConCredito('15');
        $fiar = ['credito' => true, 'vence_el' => today()->addDays(30)->toDateString(), 'pagos' => []];

        $this->rechaza('Elige un cliente', cambios: $fiar);
        $this->vender(cambios: [...$fiar, 'cliente_id' => $cliente->id])->assertOk()->assertJson(['saldo' => '10.00']);
        $this->rechaza('Le quedan S/ 5.00', cambios: [...$fiar, 'cliente_id' => $cliente->id]);
        $this->vender(cambios: [...$fiar, 'cliente_id' => $cliente->id, 'pagos' => [$this->pago('5')]])->assertOk()->assertJson(['saldo' => '5.00']);
        $this->assertSame('55.00', $this->efectivo());

        $this->get('/fiados')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('resumen.deuda', '15.00')->where('clientes.data.0.deuda', '15.00')->has('clientes.data.0.ventas', 2));
        $abonar = fn (string $monto) => $this->post("/fiados/{$cliente->id}/abonos", ['monto' => $monto, 'metodo_pago_id' => $this->metodo('Efectivo')]);
        $abonar('15.01')->assertInertiaFlash('toast.type', 'error');
        $abonar('12')->assertInertiaFlash('toast.type', 'success');

        // Primero la deuda más antigua.
        $this->assertSame(['0.00', '3.00'], Venta::query()->orderBy('id')->pluck('saldo')->all());
        $this->assertSame('67.00', $this->efectivo());

        $abono = Abono::query()->orderBy('id')->firstOrFail();
        $this->post("/abonos/{$abono->id}/anular")->assertForbidden();
        $this->actingAs($this->admin)->post("/abonos/{$abono->id}/anular")->assertInertiaFlash('toast.message', 'Abre tu caja antes de continuar.');
        app(CajaService::class)->abrir($this->admin, $this->otraCaja(), Dinero::de(20));
        $this->post("/abonos/{$abono->id}/anular")->assertInertiaFlash('toast.type', 'success');
        $this->post("/abonos/{$abono->id}/anular")->assertInertiaFlash('toast.type', 'error');
        $this->assertSame('10.00', Venta::query()->orderBy('id')->firstOrFail()->saldo);
    }

    public function test_devolver_por_partes_suma_exacto_y_no_reembolsa_el_redondeo(): void
    {
        // 3 × S/ 5.00 − 0.03 = 14.97, que en efectivo se cobra 14.90.
        $this->vender([$this->linea('3', ['descuento' => '0.03'])], ['total' => '14.97'])->assertOk()->assertJson(['redondeo' => '0.07']);
        $venta = Venta::query()->firstOrFail();
        $detalle = $venta->detalles()->firstOrFail()->id;
        $devolver = fn (string $cantidad, bool $reingresa = true) => $this->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Vencido', 'metodo_pago_id' => $this->metodo('Efectivo'),
            'lineas' => [['detalle_id' => $detalle, 'cantidad' => $cantidad, 'reingresa' => $reingresa]],
        ]);

        $devolver('1')->assertForbidden();
        // El administrador no tiene caja: el dinero sale de la que cobró.
        $this->actingAs($this->admin);
        $devolver('1', false)->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('27.000', $this->existencia($this->producto, $this->principal())->cantidad);
        $this->assertSame('devuelta_parcial', $venta->refresh()->estado());

        $devolver('2.5')->assertInertiaFlash('toast.type', 'error');
        $devolver('2')->assertInertiaFlash('toast.type', 'success');
        $devolver('1')->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(['14.97', 'devuelta'], [$venta->refresh()->devuelto, $venta->estado()]);
        $this->assertSame('14.90', (string) Dinero::de((string) $venta->devoluciones()->sum('reembolso')));
        $this->assertSame('29.000', $this->existencia($this->producto, $this->principal())->cantidad);
        $this->assertSame('50.00', $this->efectivo());
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_devolver_un_fiado_reduce_primero_la_deuda(): void
    {
        $cliente = $this->clienteConCredito('100');
        $this->vender(cambios: ['cliente_id' => $cliente->id, 'credito' => true, 'vence_el' => today()->toDateString(), 'pagos' => [$this->pago('4')]])->assertOk();
        $venta = Venta::query()->firstOrFail();
        $datos = ['motivo' => 'x', 'lineas' => [['detalle_id' => $venta->detalles()->firstOrFail()->id, 'cantidad' => '1', 'reingresa' => true]]];

        $this->actingAs($this->admin)->post("/ventas/{$venta->id}/devolver", $datos)->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['1.00', '54.00'], [$venta->refresh()->saldo, $this->efectivo()]);

        // Lo mismo al instante es un doble clic; un momento después, otra devolución.
        $this->post("/ventas/{$venta->id}/devolver", $datos)->assertInertiaFlash('toast.type', 'warning');
        $this->assertSame('1.00', $venta->refresh()->saldo);
        $this->travel(11)->seconds();
        $this->post("/ventas/{$venta->id}/devolver", $datos)->assertInertiaFlash('toast.message', 'Elige cómo se devuelve el dinero.');
        $this->post("/ventas/{$venta->id}/devolver", [...$datos, 'metodo_pago_id' => $this->metodo('Efectivo')])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['0.00', '50.00'], [$venta->refresh()->saldo, $this->efectivo()]);
    }

    public function test_el_vendedor_deja_en_espera_y_solo_una_caja_la_recupera(): void
    {
        $vendedor = $this->usuarioConRol(RolBase::Vendedor);
        $this->actingAs($vendedor)->get('/vender')->assertOk();
        $this->vender()->assertForbidden();
        $this->get('/ventas')->assertForbidden();
        $this->postJson('/vender/espera', ['sucursal_id' => $this->principal()->id, 'cliente_id' => null, 'nota' => 'Polo rojo', 'lineas' => [$this->linea('2')]])->assertOk();

        $espera = VentaEnEspera::query()->firstOrFail();
        $this->actingAs($this->cajero)->get('/vender')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('esperas', 1)->where('esperas.0.nota', 'Polo rojo'));
        $this->postJson("/vender/espera/{$espera->id}/recuperar")->assertOk()->assertJsonPath('lineas.0.cantidad', '2');
        $this->postJson("/vender/espera/{$espera->id}/recuperar")->assertUnprocessable();
    }

    public function test_abrir_caja_una_por_persona_y_por_caja(): void
    {
        $this->post('/caja/abrir', ['caja_id' => $this->otraCaja()->id, 'monto_apertura' => '0'])->assertInertiaFlash('toast.message', 'Ya tienes una caja abierta en esta sucursal.');

        $otro = $this->usuarioConRol(RolBase::Cajero);
        $this->actingAs($otro)->post('/caja/abrir', ['caja_id' => $this->sesion->caja_id, 'monto_apertura' => '0'])->assertInertiaFlash('toast.type', 'error');
        $norte = Caja::query()->where('sucursal_id', $this->sucursal()->id)->firstOrFail();
        $this->post('/caja/abrir', ['caja_id' => $norte->id, 'monto_apertura' => '0'])->assertSessionHasErrors('caja_id');
        $this->assertDatabaseCount('sesiones_caja', 1);
    }

    public function test_el_pos_busca_por_codigo_y_muestra_otras_sucursales(): void
    {
        $norte = $this->sucursal();
        app(RegistrarMovimiento::class)->entrada($this->admin, $norte, $this->producto, Cantidad::de(7), '3', 'Inicial');
        $this->producto->codigos()->create(['codigo' => '7750001']);
        $this->producto('Aceituna');

        $this->getJson('/vender/productos?texto=7750001')->assertOk()->assertJsonCount(1)
            ->assertJson([['exacto' => true, 'disponible' => '30.000', 'otras' => [['sucursal' => 'Norte', 'cantidad' => '7.000']]]]);
        $this->getJson('/vender/productos?texto=aceit')->assertJsonCount(2)->assertJsonPath('0.exacto', false);
        $this->getJson("/vender/productos?ids[]={$this->producto->id}")->assertJsonCount(1);
        $this->vender();
        $this->getJson('/vender/productos')->assertJsonPath('0.id', $this->producto->id);
    }

    public function test_cada_cajero_ve_solo_sus_ventas_y_el_ticket_no_aparenta_ser_comprobante(): void
    {
        ApiSunatFalsa::activar()->alEnviar = 'enviado';
        ApiSunatFalsa::series($this->principal());
        $venta = $this->vender(cambios: ['tipo_documento' => '03', 'modo_envio' => 'individual'])->json('id');
        $this->get("/ventas/{$venta}/ticket")->assertOk()->assertSee('CONSTANCIA DE BOLETA B001-00000001')->assertSee('Comprobante en proceso')->assertSee('no es el comprobante de pago');
        $this->get('/ventas')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('ventas.data', 1)->where('ventas.data.0.comprobante.estado', 'enviado'));

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->get('/ventas')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('ventas.data', 0));
        $this->get("/ventas/{$venta}/ticket")->assertForbidden();
        $this->actingAs($this->admin)->get("/ventas/{$venta}/ticket")->assertOk();
    }

    public function test_configurar_cajas_y_tope_de_descuento(): void
    {
        $this->post('/configuracion/cajas', [])->assertForbidden();
        $this->actingAs($this->admin);
        $datos = ['sucursal_id' => $this->principal()->id, 'nombre' => 'Caja 1', 'activa' => true];
        $this->post('/configuracion/cajas', $datos)->assertSessionHasErrors('nombre');
        $this->post('/configuracion/cajas', [...$datos, 'nombre' => 'Rápida'])->assertSessionHasNoErrors();
        $this->put('/configuracion/descuentos', ['descuento_maximo' => '101', 'egreso_maximo' => '50'])->assertSessionHasErrors('descuento_maximo');
        $this->put('/configuracion/descuentos', ['descuento_maximo' => '20', 'egreso_maximo' => '50'])->assertSessionHasNoErrors();
        $this->get('/configuracion/cobro')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('cajas', 2)->where('descuento_maximo', '20'));
    }

    public function test_un_abono_cobrado_en_otra_sucursal_no_se_anula_desde_aqui(): void
    {
        $cliente = $this->clienteConCredito('50');
        $this->vender(cambios: ['credito' => true, 'vence_el' => today()->addDays(30)->toDateString(), 'pagos' => [], 'cliente_id' => $cliente->id])->assertOk();
        $this->post("/fiados/{$cliente->id}/abonos", ['monto' => '6', 'metodo_pago_id' => $this->metodo('Efectivo')])->assertInertiaFlash('toast.type', 'success');
        $abono = Abono::query()->firstOrFail();

        // Un encargado de otra sucursal, con su caja abierta allí.
        $norte = $this->sucursal();
        $encargado = $this->usuarioConPermisos(...[...$this->permisosIniciales(RolBase::Cajero), Permiso::VentasDevolver]);
        $encargado->sucursales()->sync([$norte->id]);
        app(CajaService::class)->abrir($encargado, Caja::query()->create(['sucursal_id' => $norte->id, 'nombre' => 'Caja Norte'])->refresh(), Dinero::de(100));

        $this->actingAs($encargado)->post("/abonos/{$abono->id}/anular")
            ->assertInertiaFlash('toast.message', 'Este abono se cobró en otra sucursal: anúlalo desde allí.');
        $this->assertNull($abono->refresh()->anulado_at);
        $this->assertSame('4.00', Venta::query()->firstOrFail()->saldo);
        $this->assertSame(0, MovimientoCaja::query()->where('monto', '<', 0)->count());
    }

    public function test_el_dinero_se_devuelve_por_donde_entro_y_desde_la_caja_propia(): void
    {
        $this->vender(cambios: ['pagos' => [['metodo_pago_id' => $this->metodo('Yape'), 'monto' => '10', 'referencia' => '123456']]])->assertOk();
        $venta = Venta::query()->firstOrFail();
        $detalle = $venta->detalles()->firstOrFail()->id;
        $encargado = $this->usuarioConPermisos(...[...$this->permisosIniciales(RolBase::Cajero), Permiso::VentasDevolver, Permiso::VentasVerTodas]);
        $devolver = fn (string $cantidad, string $metodo) => $this->actingAs($encargado)->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Cambio', 'metodo_pago_id' => $this->metodo($metodo),
            'lineas' => [['detalle_id' => $detalle, 'cantidad' => $cantidad, 'reingresa' => true]],
        ]);

        // Sin caja propia no sale de la del cajero que cobró.
        $devolver('1', 'Yape')->assertInertiaFlash('toast.message', 'Abre una caja: el dinero devuelto debe salir de ella.');
        app(CajaService::class)->abrir($encargado, $this->otraCaja(), Dinero::de(100));

        // Se pagó con Yape: no se entrega en efectivo, ni por fracciones de una unidad.
        $devolver('1', 'Efectivo')->assertInertiaFlash('toast.message', 'Esta venta no se pagó con Efectivo. Devuelve el dinero por el medio con que se pagó.');
        $devolver('0.5', 'Yape')->assertInertiaFlash('toast.message', 'Aceite se devuelve en unidades enteras.');
        $devolver('1', 'Yape')->assertInertiaFlash('toast.type', 'success');

        $this->assertSame('5.00', $venta->refresh()->devuelto);
        // La caja del cajero que cobró no se tocó.
        $this->assertSame('50.00', $this->efectivo());
        $this->assertSame(0, MovimientoCaja::query()->where('sesion_caja_id', $this->sesion->id)->where('monto', '<', 0)->count());
    }

    public function test_un_doble_clic_registra_un_solo_abono(): void
    {
        $cliente = $this->clienteConCredito('50');
        $this->vender(cambios: ['credito' => true, 'vence_el' => today()->addDays(30)->toDateString(), 'pagos' => [], 'cliente_id' => $cliente->id])->assertOk();
        $abonar = fn (string $monto) => $this->post("/fiados/{$cliente->id}/abonos", ['monto' => $monto, 'metodo_pago_id' => $this->metodo('Efectivo')]);

        // Rechazado: se corrige y reenvía de inmediato.
        $abonar('99')->assertInertiaFlash('toast.type', 'error');
        $abonar('99')->assertInertiaFlash('toast.type', 'error');

        $abonar('3')->assertInertiaFlash('toast.type', 'success');
        $abonar('3')->assertInertiaFlash('toast.type', 'warning');
        $this->assertSame(1, Abono::query()->count());
        $this->assertSame('7.00', Venta::query()->firstOrFail()->saldo);
    }

    public function test_un_uuid_ajeno_no_devuelve_la_venta_de_otro(): void
    {
        $datos = $this->datos();
        $this->postJson('/ventas', $datos)->assertOk();
        app(CajaService::class)->abrir($this->admin, $this->otraCaja(), Dinero::de(0));

        $this->actingAs($this->admin)->postJson('/ventas', $datos)->assertUnprocessable()
            ->assertJsonMissingPath('total')->assertJsonPath('message', 'No se pudo registrar la venta. Recarga la página y vuelve a intentarlo.');
        $this->assertDatabaseCount('ventas', 1);
    }

    /** @param  array<string, mixed>  $cambios
     * @return array<string, mixed> */
    private function linea(string $cantidad, array $cambios = []): array
    {
        return ['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => $cantidad, 'descuento' => '0', ...$cambios];
    }

    /** @return array<string, mixed> */
    private function pago(string $monto, ?int $metodo = null): array
    {
        return ['metodo_pago_id' => $metodo ?? $this->metodo('Efectivo'), 'monto' => $monto, 'referencia' => null];
    }

    /**
     * @param  list<array<string, mixed>>|null  $lineas
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(?array $lineas = null, array $cambios = []): array
    {
        return [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '10',
            'lineas' => $lineas ?? [$this->linea('2')], 'pagos' => [$this->pago('20')], ...$cambios,
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $lineas
     * @param  array<string, mixed>  $cambios
     * @return TestResponse<Response>
     */
    private function vender(?array $lineas = null, array $cambios = []): TestResponse
    {
        return $this->postJson('/ventas', $this->datos($lineas, $cambios));
    }

    /**
     * @param  list<array<string, mixed>>|null  $lineas
     * @param  array<string, mixed>  $cambios
     */
    private function rechaza(string $mensaje, ?array $lineas = null, array $cambios = []): void
    {
        $respuesta = $this->vender($lineas, $cambios)->assertUnprocessable();
        $this->assertStringContainsString($mensaje, $respuesta->json('message'));
    }

    private function metodo(string $nombre): int
    {
        return (int) MetodoPago::query()->where('nombre', $nombre)->value('id');
    }

    private function efectivo(): string
    {
        return (string) app(CajaService::class)->efectivo($this->sesion);
    }

    private function otraCaja(): Caja
    {
        return Caja::query()->create(['sucursal_id' => $this->principal()->id, 'nombre' => 'Caja 2'])->refresh();
    }

    private function clienteConCredito(string $limite): Cliente
    {
        return Cliente::query()->create(['nombre' => 'Vecina', 'limite_credito' => $limite])->refresh();
    }
}
