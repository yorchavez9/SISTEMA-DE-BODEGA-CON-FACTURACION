<?php

namespace Tests\Feature\Compras;

use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ConciliacionSireTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Proveedor $proveedor;

    private string $periodo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $this->proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA']);
        $this->periodo = today()->format('Ym');
    }

    public function test_cruza_las_compras_del_mes_con_las_que_sunat_tiene(): void
    {
        $api = ApiSunatFalsa::activar();
        $this->comprar('123', '141.60');
        $this->comprar('124', '50.00');
        $this->comprar('200', '30.00');
        $api->sireComprobantes[$this->periodo] = [
            // SUNAT escribe el número con ceros a la izquierda: es la misma.
            $this->deSunat('20100070970', 'F001', '00000123', '141.60', '21.60'),
            $this->deSunat('20100070970', 'F001', '124', '55.00', '8.39'),
            $this->deSunat('20605100016', 'F002', '9', '118.00', '18.00'),
        ];

        // Nada pedido todavía: la API responde que el SIRE no está activado.
        $this->conciliacion(fn (AssertableInertia $pagina) => $pagina->where('conciliacion.estado', 'sin_pedir'));

        $this->post('/compras/conciliar-sunat', ['periodo' => $this->periodo])->assertRedirect("/compras/conciliar-sunat?periodo={$this->periodo}");
        $this->assertTrue($api->sireActivo);
        $this->assertSame('success', Inertia::getFlashed()['toast']['type'] ?? null);

        // SUNAT aún la prepara: no se muestra un cruce a medias.
        $api->sireTermina = false;
        $this->conciliacion(fn (AssertableInertia $pagina) => $pagina
            ->where('conciliacion.estado', 'preparando')->where('conciliacion.ticket', $api->sireTickets[0]['num_ticket']));

        $api->sireTermina = true;
        $this->conciliacion(fn (AssertableInertia $pagina) => $pagina
            ->where('conciliacion.estado', 'lista')
            ->where('conciliacion.resumen', ['coincide' => 1, 'falta' => 1, 'diferencia' => 1, 'no_esta' => 1, 'igv_sin_registrar' => '18.00'])
            ->where('conciliacion.filas.0.situacion', 'falta')
            ->where('conciliacion.filas.0.documento', 'F002-9')
            ->where('conciliacion.filas.0.total_sistema', null)
            ->where('conciliacion.filas.1.situacion', 'diferencia')
            ->where('conciliacion.filas.1.total_sunat', '55.00')
            ->where('conciliacion.filas.1.total_sistema', '50.00')
            ->where('conciliacion.filas.2.situacion', 'no_esta')
            ->where('conciliacion.filas.2.documento', 'F001-200')
            ->where('conciliacion.filas.3.situacion', 'coincide')
            ->where('conciliacion.filas.3.documento', 'F001-123'));
    }

    public function test_explica_lo_que_falta_y_no_inventa_resultados(): void
    {
        $this->conciliacion(fn (AssertableInertia $pagina) => $pagina->where('conciliacion.estado', 'sin_conexion'));
        $this->post('/compras/conciliar-sunat', ['periodo' => $this->periodo]);
        $this->assertSame('Primero conecta la API de facturación en Configuración.', Inertia::getFlashed()['toast']['message'] ?? null);

        $api = ApiSunatFalsa::activar();
        $api->sireRechazo = 'Credenciales SUNAT inválidas para el SIRE.';
        $this->post('/compras/conciliar-sunat', ['periodo' => $this->periodo]);
        $this->assertStringContainsString('usuario secundario SOL', (string) (Inertia::getFlashed()['toast']['message'] ?? ''));
        $this->assertFalse($api->sireActivo);
        $this->assertSame([], $api->sireTickets);

        // Un periodo fuera de los últimos doce meses no se pide.
        $this->post('/compras/conciliar-sunat', ['periodo' => '201901'])->assertSessionHasErrors('periodo');
    }

    public function test_solo_quien_gestiona_compras(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));

        $this->get('/compras/conciliar-sunat')->assertForbidden();
        $this->post('/compras/conciliar-sunat', ['periodo' => $this->periodo])->assertForbidden();
    }

    private function conciliacion(callable $comprobar): void
    {
        $this->get("/compras/conciliar-sunat?periodo={$this->periodo}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('compras/conciliar-sunat')
            ->missing('conciliacion')
            ->loadDeferredProps(fn (AssertableInertia $diferida) => $comprobar($diferida)));
    }

    private function comprar(string $numero, string $importe): void
    {
        $this->travel(11)->seconds();
        $this->post('/compras', [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => $this->proveedor->id,
            'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => $numero, 'fecha' => today()->toDateString(),
            'condicion' => 'credito', 'vence_el' => today()->addDays(30)->toDateString(), 'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
            'lineas' => [['producto_id' => $this->producto("Aceite {$numero}")->id, 'presentacion_id' => null, 'cantidad' => '10', 'importe' => $importe]],
        ])->assertSessionHasNoErrors();
    }

    /** @return array<string, mixed> Como guarda la API cada línea de la propuesta. */
    private function deSunat(string $ruc, string $serie, string $numero, string $total, string $igv): array
    {
        return [
            'id' => random_int(1, 99999), 'per_tributario' => $this->periodo, 'fase' => 'propuesta', 'car_sunat' => $ruc.'01'.$serie.$numero,
            'fec_emision' => today()->toDateString().'T00:00:00.000000Z', 'cod_tipo_cdp' => '01', 'num_serie_cdp' => $serie, 'num_cdp' => $numero,
            'tipo_doc_proveedor' => '6', 'num_doc_proveedor' => $ruc, 'razon_social_proveedor' => 'PROVEEDOR '.$ruc, 'cod_moneda' => 'PEN',
            'mto_bi_gravada' => '0.00', 'mto_igv' => $igv, 'mto_bi_no_gravada' => '0.00', 'mto_total' => $total, 'incluido' => true,
        ];
    }
}
