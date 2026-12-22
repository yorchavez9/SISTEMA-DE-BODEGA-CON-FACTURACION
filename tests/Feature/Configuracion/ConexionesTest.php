<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Rules\UrlDeApi;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConexionesTest extends TestCase
{
    use RefreshDatabase;

    private const string RUC = '20100070970';

    private const string URL = 'https://8.8.8.8/api/v1';

    private const string KEY = 'clave-muy-secreta-0001';

    private const string SECRET = 'secreto-muy-secreto-0002';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Empresa::principal()->update(['ruc' => self::RUC]);
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_las_credenciales_se_cifran_y_nunca_llegan_al_navegador_ni_al_historial(): void
    {
        $this->guardar()->assertSessionHasNoErrors();
        $this->put('/configuracion/conexiones/documentos', ['token' => 'token-privado-de-apisperu-3'])->assertSessionHasNoErrors();

        $this->assertSame(self::KEY, ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->api_key);
        $crudo = json_encode([DB::table('conexiones_facturacion')->get(), DB::table('conexion_documentos')->get(), Auditoria::query()->get()]);
        $pagina = $this->get('/configuracion/conexiones')->assertOk()->getContent();

        foreach ([self::KEY, self::SECRET, 'token-privado-de-apisperu-3'] as $secreto) {
            $this->assertStringNotContainsString($secreto, (string) $crudo);
            $this->assertStringNotContainsString($secreto, (string) $pagina);
        }
    }

    public function test_un_formulario_rechazado_no_deja_credenciales_en_la_sesion(): void
    {
        $this->guardar(['entorno' => 'otro'])->assertSessionHasErrors('entorno');

        $this->assertStringNotContainsString(self::SECRET, (string) json_encode(session()->all()));
    }

    public function test_con_otra_app_key_se_pueden_escribir_de_nuevo_las_credenciales(): void
    {
        $this->guardar();
        DB::table('conexiones_facturacion')->update(['api_key' => 'cifrada-con-otra-clave', 'api_secret' => 'cifrada-con-otra-clave']);

        $this->get('/configuracion/conexiones')->assertOk();
        $this->guardar(['api_key' => '', 'api_secret' => ''])->assertSessionHasErrors(['api_key', 'api_secret']);
        $this->guardar()->assertSessionHasNoErrors();
        $this->assertSame(self::SECRET, ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->api_secret);
    }

    public function test_cambiar_la_direccion_exige_escribir_de_nuevo_las_credenciales(): void
    {
        $this->guardar();

        $this->guardar(['base_url' => 'https://1.1.1.1/api', 'api_key' => '', 'api_secret' => ''])
            ->assertSessionHasErrors(['api_key', 'api_secret']);
        $this->assertSame(self::URL, ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->base_url);

        // Con la misma dirección, dejarlas vacías conserva las guardadas.
        $this->guardar(['api_key' => '', 'api_secret' => ''])->assertSessionHasNoErrors();
        $this->assertSame(self::SECRET, ConexionFacturacion::deEmpresa(Empresa::principal()->id)->api_secret);
    }

    /** @return array<string, array{string, bool}> */
    public static function direcciones(): array
    {
        return [
            'pública' => [self::URL, true],
            'sin https' => ['http://8.8.8.8/api', false],
            'equipo local' => ['https://127.0.0.1/api', false],
            'red interna' => ['https://192.168.1.10/api', false],
            'metadatos de la nube' => ['https://169.254.169.254/', false],
            'con usuario' => ['https://a:b@8.8.8.8/', false],
        ];
    }

    #[DataProvider('direcciones')]
    public function test_la_direccion_debe_ser_publica_y_segura(string $url, bool $esperado): void
    {
        $this->assertSame($esperado, UrlDeApi::esSegura($url));
    }

    public function test_pasar_a_produccion_pide_confirmacion(): void
    {
        $this->guardar(['entorno' => 'production'])->assertSessionHasErrors('confirmado');
        $this->guardar(['entorno' => 'production', 'confirmado' => true])->assertSessionHasNoErrors();
    }

    public function test_solo_se_verifica_si_responde_con_el_ruc_de_la_empresa(): void
    {
        $this->guardar();
        Http::fake(['*' => Http::sequence()
            ->push(['estado' => 'exito', 'datos' => ['ruc' => '20131312955']])
            ->push(['estado' => 'exito', 'datos' => ['ruc' => self::RUC, 'entorno' => 'beta']])
            ->push(['estado' => 'error', 'mensaje' => 'No autorizado'], 401),
        ]);

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/probar')->assertInertiaFlash('toast.type', 'error');
        $this->assertNull(ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->verificada_at);

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/probar')->assertInertiaFlash('toast.type', 'success');
        $this->assertNotNull(ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->verificada_at);
        Http::assertSent(fn (Request $peticion): bool => $peticion->url() === self::URL.'/empresa'
            && $peticion->hasHeader('X-Api-Key', self::KEY) && $peticion->hasHeader('X-Api-Secret', self::SECRET));

        // Si deja de responder bien, pierde la verificación.
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/probar')->assertInertiaFlash('toast.type', 'error');
        $this->assertNull(ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->verificada_at);
    }

    public function test_apisperu_no_se_da_por_valido_con_un_200_sin_datos(): void
    {
        ConexionDocumentos::create(['token' => 'abc']);
        Http::fake(['*' => Http::sequence()
            ->push(['success' => false, 'message' => 'No se encontraron resultados'])
            ->push(['ruc' => self::RUC, 'razonSocial' => 'EMPRESA SA']),
        ]);

        $this->post('/configuracion/conexiones/documentos/probar')->assertInertiaFlash('toast.type', 'error');
        $this->assertNull(ConexionDocumentos::actual()?->verificada_at);

        $this->post('/configuracion/conexiones/documentos/probar')->assertInertiaFlash('toast.type', 'success');
        $this->assertNotNull(ConexionDocumentos::actual()?->verificada_at);
    }

    public function test_un_fallo_de_red_no_revela_el_token(): void
    {
        ConexionDocumentos::create(['token' => 'token-privado']);
        Log::spy();
        Http::fake(fn (Request $peticion) => throw new ConnectionException('cURL error 28 for '.$peticion->url()));

        $this->post('/configuracion/conexiones/documentos/probar')
            ->assertInertiaFlash('toast.message', 'APIsPERU no respondió. Vuelve a intentarlo en un momento.');

        Log::shouldNotHaveReceived('error');
    }

    public function test_configuracion_no_da_acceso_a_las_credenciales(): void
    {
        $this->actingAs($this->usuarioConPermisos(Permiso::ConfiguracionGestionar));

        $this->followingRedirects()->get('/configuracion/empresas')->assertOk();
        $this->get('/configuracion/conexiones')->assertForbidden();
        $this->guardar()->assertForbidden();
    }

    /** @param  array<string, mixed>  $cambios */
    private function guardar(array $cambios = []): TestResponse
    {
        return $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/conexion', [
            'base_url' => self::URL, 'api_key' => self::KEY, 'api_secret' => self::SECRET, 'entorno' => 'beta', ...$cambios,
        ]);
    }
}
