<?php

namespace Tests\Feature\Facturacion;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\Venta;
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

class GuiasDeVentaTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private ApiSunatFalsa $api;

    private Producto $producto;

    private Cliente $cliente;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['ruc' => '20000000001', 'razon_social' => 'BODEGA SAC', 'regimen' => Regimen::Mype, 'igv_tasa' => '18.00']);
        $this->principal()->update(['direccion' => 'Av. Lima 123', 'ubigeo' => '150101']);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->producto = $this->producto('Aceite', datos: ['codigo_interno' => 'ACE1']); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->producto, Cantidad::de(50), '3', 'Inicial');
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(100));
        $this->cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa Quispe', 'direccion' => 'Jr. Las Flores 123'])->refresh();
        $this->actingAs($this->admin);
        $this->api = ApiSunatFalsa::activar();
        ApiSunatFalsa::series($this->principal());
        (new Serie)->forceFill([
            'sucursal_id' => $this->principal()->id, 'tipo_comprobante' => TipoComprobante::GuiaRemision, 'serie' => 'T001',
            'entorno' => Entorno::Beta, 'activa' => true, 'sincronizada_at' => now(),
        ])->save();
    }

    public function test_el_reparto_en_moto_va_al_cliente_con_su_boleta_y_sin_conductor(): void
    {
        $venta = $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual']);
        $this->assertSame(EstadoComprobante::Aceptado, $venta->comprobante?->estado);

        $this->getJson("/ventas/{$venta->id}/guia")->assertOk()
            ->assertJsonPath('puede_emitir', true)->assertJsonPath('guia', null)
            ->assertJsonPath('destinatario', 'Rosa Quispe · 45678912')
            ->assertJsonPath('sugerido.m1l', true)
            ->assertJsonPath('sugerido.llegada_direccion', 'Jr. Las Flores 123')
            ->assertJsonPath('sugerido.llegada_ubigeo', '150101');

        $this->emitir($venta, ['placa' => '1234-ab'])->assertOk()->assertJsonPath('guia.estado', 'enviada')->assertJsonPath('guia.datos.m1l', true);

        $enviada = $this->api->guias[1]['solicitud'];
        $this->assertSame(['01', '02', '1', '45678912', 'Rosa Quispe', '150101', '150105', 'Jr. Las Flores 123', '1234AB'], [
            $enviada['cod_traslado'], $enviada['mod_traslado'], $enviada['destinatario']['tipo_doc'], $enviada['destinatario']['num_doc'],
            $enviada['destinatario']['razon_social'], $enviada['partida_ubigeo'], $enviada['llegada_ubigeo'], $enviada['llegada_direccion'],
            $enviada['vehiculo']['placa'],
        ]);
        $this->assertSame(['SUNAT_Envio_IndicadorTrasladoVehiculoM1L'], $enviada['indicadores']);
        $this->assertArrayNotHasKey('conductor', $enviada);
        $this->assertSame([['tipo_codigo' => '03', 'numero' => $venta->comprobante->serie.'-'.$venta->comprobante->correlativo, 'ruc_emisor' => '20000000001']], $enviada['doc_relacionado']);
        $this->assertEquals([['descripcion' => 'Aceite', 'cantidad' => 2, 'unidad' => 'NIU', 'codigo' => 'ACE1']], $enviada['items']);

        $guia = GuiaRemision::query()->firstOrFail();
        $this->assertSame([$venta->id, null], [$guia->venta_id, $guia->transferencia_id]);
        $this->assertDatabaseHas('auditorias', ['accion' => 'guia.emitida']);

        // Solo SUNAT la da por aceptada; el listado de ventas la muestra.
        $this->travel(2)->minutes();
        $this->postJson("/ventas/guias/{$guia->id}/consultar")->assertOk()->assertJsonPath('guia.estado', 'aceptada');
        $this->get('/ventas')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('ventas.data.0.guia.nombre', 'Guía T001-1')->where('ventas.data.0.guia.estado', 'aceptada'));
        $this->get("/ventas/guias/{$guia->id}/pdf")->assertOk();

        $this->emitir($venta)->assertUnprocessable()->assertJsonPath('message', 'Esta venta ya tiene una guía de remisión.');
    }

    public function test_con_otro_vehiculo_pide_placa_y_conductor_y_lleva_solo_lo_no_devuelto(): void
    {
        $venta = $this->vender(['lineas' => [$this->linea('4')], 'total' => '20', 'pagos' => [$this->pago('20')]]);
        $this->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Vencido', 'metodo_pago_id' => $this->pago('0')['metodo_pago_id'],
            'lineas' => [['detalle_id' => $venta->detalles()->firstOrFail()->id, 'cantidad' => '1', 'reingresa' => true]],
        ])->assertInertiaFlash('toast.type', 'success');

        $this->emitir($venta, ['m1l' => false, 'placa' => null, 'conductor_dni' => null])->assertUnprocessable()
            ->assertJsonValidationErrors(['placa', 'conductor_dni', 'conductor_nombres', 'conductor_apellidos', 'conductor_licencia']);
        $this->emitir($venta, ['llegada_ubigeo' => '1501', 'llegada_direccion' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors(['llegada_ubigeo', 'llegada_direccion']);

        $this->emitir($venta, [...$this->conductor(), 'm1l' => false])->assertOk();
        $enviada = $this->api->guias[1]['solicitud'];
        $this->assertSame(['ABC123', '12345678', 'Q12345678'], [$enviada['vehiculo']['placa'], $enviada['conductor']['num_doc'], $enviada['conductor']['licencia']]);
        $this->assertArrayNotHasKey('indicadores', $enviada);
        // Nota de venta: no hay comprobante que relacionar.
        $this->assertArrayNotHasKey('doc_relacionado', $enviada);
        $this->assertEquals(3, $enviada['items'][0]['cantidad']);
    }

    public function test_un_dato_rechazado_se_corrige_con_el_mismo_numero(): void
    {
        $venta = $this->vender();
        $this->api->fallas = ['422'];
        $this->emitir($venta)->assertOk()->assertJsonPath('guia.estado', 'error_datos');
        $guia = GuiaRemision::query()->firstOrFail();

        $this->putJson("/ventas/guias/{$guia->id}", [...$this->datos(), 'llegada_direccion' => 'Jr. Las Flores 125'])->assertOk()->assertJsonPath('guia.estado', 'enviada');
        $this->assertSame([1, 'Jr. Las Flores 125'], [$guia->refresh()->correlativo, $this->api->guias[1]['solicitud']['llegada_direccion']]);
    }

    public function test_sin_cliente_identificado_o_de_otra_persona_no_se_emite(): void
    {
        $sinCliente = $this->vender(['cliente_id' => null]);
        $this->getJson("/ventas/{$sinCliente->id}/guia")->assertOk()->assertJsonPath('puede_emitir', false)
            ->assertJsonPath('motivo', 'La guía va a nombre del cliente: la venta debe tener un cliente con DNI o RUC.');
        $this->emitir($sinCliente)->assertUnprocessable();
        $this->assertSame([], $this->api->guias);

        // Un cajero no ve la guía de una venta ajena, ni la de un traslado.
        $venta = $this->vender();
        $this->emitir($venta)->assertOk();
        $guia = GuiaRemision::query()->firstOrFail();
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->actingAs($cajero)->getJson("/ventas/{$venta->id}/guia")->assertForbidden();
        $this->postJson("/ventas/guias/{$guia->id}/consultar")->assertForbidden();
        $this->get("/ventas/guias/{$guia->id}/pdf")->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return TestResponse<Response>
     */
    private function emitir(Venta $venta, array $cambios = []): TestResponse
    {
        return $this->postJson("/ventas/{$venta->id}/guia", [...$this->datos(), ...$cambios]);
    }

    /** @return array<string, mixed> */
    private function datos(): array
    {
        return [
            'fecha_traslado' => today()->toDateString(), 'peso_total' => '2', 'num_bultos' => 1, 'm1l' => true,
            'placa' => null, 'conductor_dni' => null, 'conductor_nombres' => null, 'conductor_apellidos' => null, 'conductor_licencia' => null,
            'llegada_direccion' => 'Jr. Las Flores 123', 'llegada_ubigeo' => '150105', 'nota' => null,
        ];
    }

    /** @return array<string, string> */
    private function conductor(): array
    {
        return ['placa' => 'abc-123', 'conductor_dni' => '12345678', 'conductor_nombres' => 'Juan', 'conductor_apellidos' => 'Pérez Soto', 'conductor_licencia' => 'q12345678'];
    }

    /** @param  array<string, mixed>  $cambios */
    private function vender(array $cambios = []): Venta
    {
        $this->travel(11)->seconds();
        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => $this->cliente->id,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '10',
            'lineas' => [$this->linea('2')], 'pagos' => [$this->pago('10')], ...$cambios,
        ])->assertOk();

        return Venta::query()->latest('id')->firstOrFail()->load('comprobante');
    }

    /** @return array<string, mixed> */
    private function linea(string $cantidad): array
    {
        return ['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => $cantidad, 'descuento' => '0'];
    }

    /** @return array<string, mixed> */
    private function pago(string $monto): array
    {
        return ['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => $monto, 'referencia' => null];
    }
}
