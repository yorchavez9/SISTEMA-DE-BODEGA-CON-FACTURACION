<?php

namespace Tests\Feature\Facturacion;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class GuiasRemisionTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private ApiSunatFalsa $api;

    private Producto $producto;

    private Sucursal $norte;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = $this->usuarioConRol(RolBase::Administrador);
        $this->api = ApiSunatFalsa::activar();
        Empresa::principal()->update(['ruc' => '20000000001', 'razon_social' => 'BODEGA SAC']);
        $this->principal()->update(['direccion' => 'Av. Lima 123', 'ubigeo' => '150101']);
        $this->norte = $this->sucursal();
        $this->norte->update(['direccion' => 'Jr. Norte 456', 'ubigeo' => '150135']);
        $this->serieGuia($this->principal());
        $this->producto = $this->producto('Aceite', datos: ['codigo_interno' => 'ACE1']);
        app(RegistrarMovimiento::class)->entrada($admin, $this->principal(), $this->producto, Cantidad::de(10), '2', 'Inicial');
        $this->actingAs($admin);
    }

    public function test_emite_la_guia_del_traslado_y_queda_aceptada_solo_cuando_sunat_responde(): void
    {
        $transferencia = $this->transferir();

        $this->getJson("/transferencias/{$transferencia->id}/guia")->assertOk()
            ->assertJsonPath('guia', null)->assertJsonPath('puede_emitir', true);
        $this->emitir($transferencia)->assertOk()->assertJsonPath('guia.estado', 'enviada');

        $guia = GuiaRemision::query()->firstOrFail();
        $this->assertSame(['T001', 1, EstadoGuia::Enviada], [$guia->serie, $guia->correlativo, $guia->estado]);
        $enviada = $this->api->guias[1]['solicitud'];
        $this->assertSame(['04', '02', '20000000001', '150101', '150135', '0001', 'ABC123', 'Q12345678'], [
            $enviada['cod_traslado'], $enviada['mod_traslado'], $enviada['destinatario']['num_doc'],
            $enviada['partida_ubigeo'], $enviada['llegada_ubigeo'], $enviada['llegada_cod_local'],
            $enviada['vehiculo']['placa'], $enviada['conductor']['licencia'],
        ]);
        $this->assertEquals([['descripcion' => 'Aceite', 'cantidad' => 6, 'unidad' => 'NIU', 'codigo' => 'ACE1']], $enviada['items']);

        // Pasado el tiempo de espera, la consulta trae la respuesta de SUNAT.
        $this->travel(2)->minutes();
        $this->postJson("/guias/{$guia->id}/consultar")->assertOk()->assertJsonPath('guia.estado', 'aceptada')->assertJsonPath('guia.pdf', true);
        $this->assertNotNull($guia->refresh()->aceptada_at);

        $this->get('/transferencias')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('transferencias.data.0.guia.nombre', 'Guía T001-1')->where('transferencias.data.0.guia.estado', 'aceptada'));
        $this->get("/guias/{$guia->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Una sola guía por traslado; la siguiente propuesta repite vehículo y conductor.
        $this->emitir($transferencia)->assertUnprocessable()->assertJsonPath('message', 'Este traslado ya tiene una guía de remisión.');
        $this->getJson("/transferencias/{$transferencia->id}/guia")->assertJsonPath('puede_emitir', false)
            ->assertJsonPath('sugerido.placa', 'ABC123')->assertJsonPath('sugerido.conductor_nombres', 'Juan');
    }

    public function test_espera_el_ticket_y_si_el_primer_envio_fallo_lo_reenvia(): void
    {
        $this->emitir($this->transferir())->assertOk();
        $guia = GuiaRemision::query()->firstOrFail();

        $this->api->guiaAlConsultar = 'sin_ticket';
        $this->travel(2)->minutes();
        $this->postJson("/guias/{$guia->id}/consultar")->assertJsonPath('guia.estado', 'enviada');

        $this->api->guiaAlConsultar = 'fallo_inicial';
        $this->travel(5)->minutes();
        $this->postJson("/guias/{$guia->id}/consultar")->assertJsonPath('guia.estado', 'enviada');
        $this->assertSame([1], $this->api->guiasReenviadas);

        $this->travel(10)->minutes();
        $this->postJson("/guias/{$guia->id}/consultar")->assertJsonPath('guia.estado', 'aceptada');
    }

    public function test_sin_respuesta_se_repite_con_la_misma_clave_y_no_se_duplica(): void
    {
        $this->api->fallas = ['timeout_despues'];
        $this->emitir($this->transferir())->assertOk()->assertJsonPath('guia.estado', 'por_emitir');
        $guia = GuiaRemision::query()->firstOrFail();

        $this->travel(5)->minutes();
        $this->artisan('facturacion:procesar')->assertSuccessful();

        // La API ya la había creado: con la misma clave devuelve la misma guía.
        $this->assertCount(1, $this->api->guias);
        $this->assertSame(EstadoGuia::Enviada, $guia->refresh()->estado);
        $this->assertSame(1, $guia->api_id);
    }

    public function test_un_dato_rechazado_por_la_api_se_corrige_con_el_mismo_numero(): void
    {
        $this->api->fallas = ['422'];
        $this->emitir($this->transferir())->assertOk()->assertJsonPath('guia.estado', 'error_datos');
        $guia = GuiaRemision::query()->firstOrFail();
        $clave = $guia->clave;

        $this->putJson("/guias/{$guia->id}", [...$this->datos(), 'placa' => 'XYZ-987'])->assertOk()->assertJsonPath('guia.estado', 'enviada');

        $guia->refresh();
        $this->assertSame([1, 'XYZ987'], [$guia->correlativo, $this->api->guias[1]['solicitud']['vehiculo']['placa']]);
        $this->assertNotSame($clave, $guia->clave);
        $this->assertDatabaseHas('auditorias', ['accion' => 'guia.corregida']);
        $this->putJson("/guias/{$guia->id}", $this->datos())->assertUnprocessable();
    }

    public function test_si_sunat_la_rechaza_el_traslado_puede_tener_otra_con_otro_numero(): void
    {
        $transferencia = $this->transferir();
        $this->emitir($transferencia)->assertOk();
        $this->api->guiaAlConsultar = 'rechazado';
        $this->travel(2)->minutes();
        $guia = GuiaRemision::query()->firstOrFail();
        $this->postJson("/guias/{$guia->id}/consultar")->assertJsonPath('guia.estado', 'rechazada')->assertJsonPath('guia.codigo_sunat', '2554');

        $this->emitir($transferencia)->assertOk();
        $this->assertSame(2, GuiaRemision::query()->latest('id')->firstOrFail()->correlativo);
    }

    public function test_revisa_datos_series_y_sucursal_antes_de_emitir(): void
    {
        $transferencia = $this->transferir();

        $this->emitir($transferencia, ['placa' => 'A-1', 'conductor_dni' => '123', 'peso_total' => '0', 'fecha_traslado' => today()->subDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['placa', 'conductor_dni', 'peso_total', 'fecha_traslado']);

        $this->norte->update(['ubigeo' => null]);
        $this->emitir($transferencia)->assertUnprocessable()->assertJsonPath('message', 'Falta la dirección o el ubigeo de Norte en Configuración, Empresas.');
        $this->norte->update(['ubigeo' => '150135']);

        Serie::query()->where('tipo_comprobante', TipoComprobante::GuiaRemision)->update(['activa' => false]);
        $respuesta = $this->emitir($transferencia)->assertUnprocessable();
        $this->assertStringContainsString('T001', (string) $respuesta->json('message'));
        $this->assertDatabaseCount('guias_remision', 0);
        $this->assertSame([], $this->api->guias);

        // En el destino se ve la guía, pero no se emite.
        $this->put('/sucursal-activa', ['sucursal' => $this->norte->id]);
        $this->getJson("/transferencias/{$transferencia->id}/guia")->assertOk()->assertJsonPath('puede_emitir', false);
        $this->emitir($transferencia)->assertForbidden();

        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->getJson("/transferencias/{$transferencia->id}/guia")->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return TestResponse<Response>
     */
    private function emitir(Transferencia $transferencia, array $cambios = []): TestResponse
    {
        return $this->postJson("/transferencias/{$transferencia->id}/guia", [...$this->datos(), ...$cambios]);
    }

    /** @return array<string, mixed> */
    private function datos(): array
    {
        return [
            'fecha_traslado' => today()->toDateString(), 'peso_total' => '12.5', 'num_bultos' => 2,
            'placa' => 'abc-123', 'conductor_dni' => '12345678', 'conductor_nombres' => 'Juan',
            'conductor_apellidos' => 'Pérez Soto', 'conductor_licencia' => 'q12345678', 'nota' => null,
        ];
    }

    private function transferir(): Transferencia
    {
        $this->post('/transferencias', [
            'sucursal_id' => $this->principal()->id, 'destino_id' => $this->norte->id,
            'lineas' => [['producto_id' => $this->producto->id, 'cantidad' => '6']],
        ])->assertInertiaFlash('toast.type', 'success');

        return Transferencia::query()->latest('id')->firstOrFail();
    }

    private function serieGuia(Sucursal $sucursal): void
    {
        (new Serie)->forceFill([
            'sucursal_id' => $sucursal->id, 'tipo_comprobante' => TipoComprobante::GuiaRemision, 'serie' => 'T001',
            'entorno' => Entorno::Beta, 'activa' => true, 'sincronizada_at' => now(),
        ])->save();
    }
}
