<?php

namespace Tests\Feature\Compras;

use App\Modules\Compras\Models\Compra;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ValidarCompraSunatTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $this->proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA']);
    }

    public function test_pregunta_a_sunat_con_los_datos_del_comprobante_y_guarda_la_respuesta(): void
    {
        $api = ApiSunatFalsa::activar();
        $compra = $this->comprar();

        $this->postJson("/compras/{$compra->id}/sunat")->assertOk()
            ->assertJsonPath('sunat.resultado', 'valido')->assertJsonPath('sunat.texto', 'Aceptado por SUNAT.')->assertJsonPath('sunat.avisos', []);

        $this->assertSame([
            'ruc_emisor' => '20100070970', 'tipo_doc' => '01', 'serie' => 'F001', 'correlativo' => '123',
            'fecha_emision' => today()->format('d/m/Y'), 'monto' => '141.60',
        ], $api->consultasCpe[0]);
        $this->assertSame('1', $compra->refresh()->sunat['estado_cp'] ?? null);
        $this->get('/compras')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('compras.data.0.sunat.resultado', 'valido')->where('compras.data.0.sin_validar', null));
    }

    public function test_avisa_si_esta_anulado_o_el_proveedor_no_esta_habido(): void
    {
        $api = ApiSunatFalsa::activar();
        $compra = $this->comprar();
        $api->cpe = [
            'encontrado' => true, 'estado_cp' => '2', 'estado_cp_descripcion' => 'ANULADO',
            'estado_ruc' => '10', 'estado_ruc_descripcion' => 'BAJA DEFINITIVA', 'cond_domi_ruc' => '12', 'cond_domi_ruc_descripcion' => 'NO HABIDO',
            'observaciones' => ['- Comprobante con observación.'],
        ];

        $this->postJson("/compras/{$compra->id}/sunat")->assertOk()
            ->assertJsonPath('sunat.resultado', 'anulado')
            ->assertJsonPath('sunat.avisos.0', 'El RUC del proveedor figura como BAJA DEFINITIVA.')
            ->assertJsonPath('sunat.avisos.2', '- Comprobante con observación.');
        $this->assertStringContainsString('NO HABIDO', $compra->refresh()->validacionSunat()['avisos'][1] ?? '');

        // Sin datos de SUNAT no se da por válido.
        $api->cpe = ['encontrado' => false, 'mensaje' => 'No se encontró el comprobante'];
        $this->postJson("/compras/{$compra->id}/sunat")->assertOk()
            ->assertJsonPath('sunat.resultado', 'no_encontrado')->assertJsonPath('sunat.avisos.0', 'No se encontró el comprobante');
    }

    public function test_explica_lo_que_falta_y_no_guarda_nada_si_la_api_falla(): void
    {
        $compra = $this->comprar();
        $this->postJson("/compras/{$compra->id}/sunat")->assertUnprocessable()
            ->assertJsonPath('message', 'Primero conecta la API de facturación en Configuración.');

        $api = ApiSunatFalsa::activar();
        $api->cpe = 'El tenant no tiene configurado client_id/client_secret para consultar SUNAT.';
        $respuesta = $this->postJson("/compras/{$compra->id}/sunat")->assertUnprocessable();
        $this->assertStringContainsString('Consulta Integrada CPE', (string) $respuesta->json('message'));
        $this->assertNull($compra->refresh()->sunat);

        $sinRuc = $this->comprar(['tipo_comprobante' => '12', 'serie' => 'T1', 'numero' => '5']);
        $this->postJson("/compras/{$sinRuc->id}/sunat")->assertUnprocessable()->assertJsonPath('message', 'Solo se validan facturas y boletas.');
        // Solo llegó la de la factura: el ticket no se consulta.
        $this->assertCount(1, $api->consultasCpe);

        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->postJson("/compras/{$compra->id}/sunat")->assertForbidden();
    }

    /** @param  array<string, mixed>  $cambios */
    private function comprar(array $cambios = []): Compra
    {
        $producto = $this->producto('Aceite');

        $this->post('/compras', [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => $this->proveedor->id,
            'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => '123', 'fecha' => today()->toDateString(),
            'condicion' => 'credito', 'vence_el' => today()->addDays(30)->toDateString(), 'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
            'lineas' => [['producto_id' => $producto->id, 'presentacion_id' => null, 'cantidad' => '24', 'importe' => '141.60']],
            ...$cambios,
        ])->assertSessionHasNoErrors();

        return Compra::query()->latest('id')->firstOrFail();
    }
}
