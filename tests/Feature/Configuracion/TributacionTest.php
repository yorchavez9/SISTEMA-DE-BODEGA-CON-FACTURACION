<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TributacionTest extends TestCase
{
    use RefreshDatabase;

    private const string RUC = '20100070970';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Empresa::principal()->update(['ruc' => self::RUC]);
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_sin_conexion_verificada_se_guarda_como_pendiente(): void
    {
        $this->conectar(verificada: false);

        $this->cambiar(['regimen' => 'mype', 'igv_tasa' => '10.50'])->assertInertiaFlash('toast.type', 'info');

        $empresa = Empresa::principal();
        $this->assertSame(Regimen::Mype, $empresa->regimen);
        $this->assertSame('10.50', $empresa->igv_tasa);
        $this->assertNull($empresa->sincronizada_at);
        Http::assertNothingSent();
    }

    public function test_con_nuevo_rus_el_igv_queda_en_cero_aunque_se_envie_otro(): void
    {
        $this->cambiar(['regimen' => 'rus', 'igv_tasa' => '18.00'])->assertSessionHasErrors('nrus_categoria');
        $this->cambiar(['regimen' => 'rus', 'nrus_categoria' => 1, 'igv_tasa' => '18.00'])->assertSessionHasNoErrors();

        $this->assertSame('0.00', Empresa::principal()->igv_tasa);
        $this->assertSame(1, Empresa::principal()->nrus_categoria);
    }

    public function test_exige_confirmacion_y_una_tasa_de_la_lista(): void
    {
        $this->cambiar(['confirmado' => false, 'igv_tasa' => '15.00'])->assertSessionHasErrors(['confirmado', 'igv_tasa']);
    }

    public function test_se_guarda_cuando_la_api_lo_confirma_sin_forzar_una_tasa_que_ya_trae(): void
    {
        $this->conectar();
        Http::fake(['*' => Http::sequence()
            ->push($this->respuesta('general', 18))
            ->push(['estado' => 'exito'])
            ->push($this->respuesta('mype', 18)),
        ]);

        $this->cambiar(['regimen' => 'mype'])->assertInertiaFlash('toast.type', 'success');

        $this->assertNotNull(Empresa::principal()->sincronizada_at);
        Http::assertNotSent(fn (Request $peticion): bool => isset($peticion['igv_rate_override']));
    }

    public function test_si_la_api_no_confirma_se_conserva_el_valor_anterior(): void
    {
        Empresa::principal()->update(['regimen' => 'general']);
        $this->conectar();
        Http::fake(['*' => Http::response($this->respuesta('general', 18))]);

        $this->cambiar(['regimen' => 'mype', 'igv_tasa' => '10.50'])->assertInertiaFlash('toast.type', 'error');

        $empresa = Empresa::principal();
        $this->assertSame(Regimen::General, $empresa->regimen);
        $this->assertSame('18.00', $empresa->igv_tasa);
        $this->assertNull($empresa->sincronizada_at);
    }

    public function test_no_modifica_en_la_api_una_empresa_con_otro_ruc(): void
    {
        $this->conectar();
        Http::fake(['*' => Http::response(['estado' => 'exito', 'datos' => ['ruc' => '20131312955']])]);

        $this->cambiar()->assertInertiaFlash('toast.type', 'error');

        Http::assertNotSent(fn (Request $peticion): bool => $peticion->method() === 'PUT');
    }

    private function conectar(bool $verificada = true): void
    {
        $conexion = new ConexionFacturacion(['empresa_id' => Empresa::principal()->id, 'base_url' => 'https://8.8.8.8/api', 'api_key' => 'k', 'api_secret' => 's', 'entorno' => 'beta']);
        $conexion->verificada_at = $verificada ? now()->toImmutable() : null;
        $conexion->save();
    }

    /** @return array<string, mixed> */
    private function respuesta(string $regimen, int $tasa): array
    {
        return ['estado' => 'exito', 'datos' => ['ruc' => self::RUC, 'tax_regime' => $regimen, 'tasa_igv_vigente' => $tasa]];
    }

    /** @param  array<string, mixed>  $cambios */
    private function cambiar(array $cambios = []): TestResponse
    {
        return $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/tributacion', ['regimen' => 'general', 'igv_tasa' => '18.00', 'confirmado' => true, ...$cambios]);
    }
}
