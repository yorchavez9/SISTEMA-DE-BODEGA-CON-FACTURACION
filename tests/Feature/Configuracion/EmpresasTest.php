<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Models\ApiLog;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\ApiSunatFalsa;
use Tests\TestCase;

class EmpresasTest extends TestCase
{
    use RefreshDatabase;

    private const string RUC = '20100070970';

    private const string RUC_B = '20601234565';

    private const string API = 'https://8.8.8.8/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        // Estas pruebas cubren el modo de varias empresas.
        config(['bodega.multiempresa' => true]);
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_con_una_sola_empresa_se_va_directo_a_ella_y_no_se_crea_ni_desactiva_otra(): void
    {
        config(['bodega.multiempresa' => false]);
        $principal = Empresa::principal();

        $this->get('/configuracion/empresas')->assertRedirect("/configuracion/empresas/{$principal->id}");
        $this->get("/configuracion/empresas/{$principal->id}")
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('multiempresa', false));
        $this->post('/configuracion/empresas', [...$this->datos(self::RUC_B), 'crear_sucursal' => false])->assertForbidden();
        $this->put("/configuracion/empresas/{$principal->id}/estado", ['activa' => false])->assertForbidden();

        $this->assertDatabaseCount('empresas', 1);
        $this->assertTrue($principal->fresh()->activa);
    }

    public function test_registra_empresas_con_su_sucursal_principal_y_un_ruc_unico(): void
    {
        $this->post('/configuracion/empresas', [...$this->datos(self::RUC_B), 'crear_sucursal' => true, 'sucursal_nombre' => 'Tienda B'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $empresa = Empresa::query()->where('ruc', self::RUC_B)->firstOrFail();
        $this->assertDatabaseHas('sucursales', ['empresa_id' => $empresa->id, 'nombre' => 'Tienda B', 'cod_local' => '0000', 'activa' => true]);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::EmpresaCreada->value, 'entidad_id' => $empresa->id]);

        $this->post('/configuracion/empresas', [...$this->datos(self::RUC_B), 'crear_sucursal' => false])->assertSessionHasErrors('ruc');
        $this->post('/configuracion/empresas', [...$this->datos('20100070971'), 'crear_sucursal' => false])->assertSessionHasErrors('ruc');

        $this->get('/configuracion/empresas')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('configuracion/empresas')->has('empresas', 2));
        $this->get("/configuracion/empresas/{$empresa->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('configuracion/empresa')->where('empresa.ruc', self::RUC_B)->where('conexion', null)->has('sucursales', 1)
            ->missing('cuenta')->loadDeferredProps(fn (AssertableInertia $diferida) => $diferida->where('cuenta.disponible', false)));
    }

    public function test_solo_se_elimina_una_empresa_sin_historia_y_nunca_en_la_api(): void
    {
        $conSucursal = $this->empresa(self::RUC_B, sucursal: true);
        $sinNada = $this->empresa('20131312955', sucursal: false);

        $this->delete("/configuracion/empresas/{$conSucursal->id}")->assertInertiaFlash('toast.type', 'error');
        $this->assertModelExists($conSucursal);

        $this->delete("/configuracion/empresas/{$sinNada->id}")->assertRedirect('/configuracion/empresas');
        $this->assertModelMissing($sinNada);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::EmpresaEliminada->value, 'entidad_id' => $sinNada->id]);
        Http::assertNothingSent();
    }

    public function test_desactivarla_apaga_sus_sucursales_y_siempre_queda_donde_trabajar(): void
    {
        $empresa = $this->empresa(self::RUC_B, sucursal: true);
        $sucursal = $empresa->sucursales()->firstOrFail();

        $this->put("/configuracion/empresas/{$empresa->id}/estado", ['activa' => false])->assertInertiaFlash('toast.type', 'success');
        $this->assertFalse($empresa->refresh()->activa);
        $this->assertFalse($sucursal->refresh()->activa);

        // La principal queda con la única sucursal activa.
        $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/estado', ['activa' => false])->assertInertiaFlash('toast.type', 'error');
        $this->assertTrue(Empresa::principal()->activa);

        // Sus sucursales no se activan mientras ella esté desactivada.
        $this->put("/configuracion/sucursales/{$sucursal->id}", [...$this->datosSucursal($sucursal), 'activa' => true])->assertInertiaFlash('toast.type', 'error');

        $this->put("/configuracion/empresas/{$empresa->id}/estado", ['activa' => true])->assertInertiaFlash('toast.type', 'success');
        $this->put("/configuracion/sucursales/{$sucursal->id}", [...$this->datosSucursal($sucursal), 'activa' => true])->assertInertiaFlash('toast.type', 'success');
        $this->assertTrue($sucursal->refresh()->activa);
    }

    public function test_la_cuenta_se_abre_en_la_api_sin_guardar_ni_registrar_secretos(): void
    {
        Empresa::principal()->update([...$this->datos(self::RUC), 'regimen' => Regimen::Mype, 'igv_tasa' => '18.00']);
        Http::fake([
            '*/registro' => Http::response(['estado' => 'exito', 'datos' => ['api_key' => 'clave-nueva', 'api_secret' => 'secreto-nuevo']], 201),
            '*/empresa' => Http::response(['estado' => 'exito', 'datos' => ['ruc' => self::RUC, 'entorno' => 'beta', 'tax_regime' => 'mype', 'tasa_igv_vigente' => 18]]),
        ]);

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/registrar', [
            'base_url' => self::API, 'entorno' => 'beta', 'plan' => 'free', 'sol_user' => 'MODDATOS', 'sol_pass' => 'clave-sol-secreta',
            'certificado' => UploadedFile::fake()->create('firma.pfx', 4), 'contrasena_certificado' => 'pass-del-certificado',
        ])->assertInertiaFlash('toast.type', 'success');

        $conexion = ConexionFacturacion::deEmpresa(Empresa::principal()->id);
        $this->assertSame(['clave-nueva', 'secreto-nuevo', Entorno::Beta], [$conexion?->api_key, $conexion?->api_secret, $conexion?->entorno]);
        $this->assertNotNull($conexion->verificada_at);
        $this->assertNotNull(Empresa::principal()->sincronizada_at);
        Http::assertSent(fn (Request $peticion) => str_ends_with($peticion->url(), '/registro') && $peticion->isMultipart() && $peticion->hasFile('certificado'));

        $historial = ApiLog::query()->get()->toJson().json_encode(ApiLog::query()->pluck('solicitud'));
        foreach (['clave-sol-secreta', 'pass-del-certificado', 'secreto-nuevo', 'clave-nueva'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $historial);
        }

        $pagina = (string) $this->get('/configuracion/empresas/'.Empresa::principal()->id)->getContent();
        $this->assertStringNotContainsString('secreto-nuevo', $pagina);
        $this->assertStringNotContainsString('clave-nueva', $pagina);

        // Con la cuenta verificada no se abre otra.
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/registrar', [
            'base_url' => self::API, 'entorno' => 'beta', 'plan' => 'free', 'sol_user' => 'X', 'sol_pass' => 'Y',
            'certificado' => UploadedFile::fake()->create('firma.pem', 4),
        ])->assertInertiaFlash('toast.type', 'error');
    }

    public function test_trae_de_la_api_los_datos_de_una_empresa_vacia_y_verifica_la_conexion(): void
    {
        Empresa::principal()->update(array_fill_keys(['ruc', 'razon_social', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'regimen'], null));
        (new ConexionFacturacion)->forceFill([
            'empresa_id' => Empresa::principal()->id, 'base_url' => self::API, 'api_key' => 'k', 'api_secret' => 's', 'entorno' => Entorno::Beta,
        ])->save();
        Http::fake(['*/empresa' => Http::response(['estado' => 'exito', 'datos' => [
            'ruc' => self::RUC, 'razon_social' => 'COMERCIAL ROSITA SAC', 'nombre_comercial' => 'Minimarket Rosita', 'direccion' => 'Av. Grau 123',
            'ubigeo' => '150101', 'departamento' => 'LIMA', 'provincia' => 'LIMA', 'distrito' => 'LIMA', 'entorno' => 'beta',
            'tax_regime' => 'mype', 'nrus_categoria' => null, 'tasa_igv_vigente' => 10.5,
        ]])]);

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/importar')
            ->assertInertiaFlash('toast.message', 'Se trajeron sus datos fiscales y su régimen de la API. La conexión quedó verificada.');

        $empresa = Empresa::principal();
        $this->assertSame([self::RUC, 'COMERCIAL ROSITA SAC', 'Minimarket Rosita', 'Av. Grau 123', '150101'], [$empresa->ruc, $empresa->razon_social, $empresa->nombre_comercial, $empresa->direccion, $empresa->ubigeo]);
        $this->assertSame([Regimen::Mype, '10.50'], [$empresa->regimen, $empresa->igv_tasa]);
        $this->assertNotNull($empresa->sincronizada_at);
        $this->assertNotNull(ConexionFacturacion::deEmpresa($empresa->id)?->verificada_at);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::EmpresaActualizada->value]);
        Http::assertNotSent(fn (Request $peticion) => $peticion->method() !== 'GET');
    }

    public function test_no_trae_datos_de_una_cuenta_con_otro_ruc(): void
    {
        $this->conectar();
        Empresa::principal()->update(['razon_social' => 'LA MIA SAC']);
        Http::fake(['*/empresa' => Http::response(['estado' => 'exito', 'datos' => ['ruc' => self::RUC_B, 'razon_social' => 'OTRA SAC', 'entorno' => 'beta']])]);

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/importar')->assertInertiaFlash('toast.type', 'error');
        $this->assertSame([self::RUC, 'LA MIA SAC'], [Empresa::principal()->ruc, Empresa::principal()->razon_social]);

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/importar')->assertForbidden();
    }

    public function test_regenerar_guarda_las_credenciales_nuevas_en_el_acto(): void
    {
        $this->conectar();
        Http::fake([
            '*/empresa/credenciales/regenerar' => Http::response(['estado' => 'exito', 'datos' => ['api_key' => 'otra-clave', 'api_secret' => 'otro-secreto']]),
            '*/empresa' => Http::response(['estado' => 'exito', 'datos' => ['ruc' => self::RUC, 'entorno' => 'beta']]),
        ]);
        $ruta = '/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/credenciales/regenerar';

        $this->post($ruta)->assertSessionHasErrors('confirmado');
        $this->post($ruta, ['confirmado' => true])->assertInertiaFlash('toast.type', 'success');

        $conexion = ConexionFacturacion::deEmpresa(Empresa::principal()->id);
        $this->assertSame(['otra-clave', 'otro-secreto'], [$conexion?->api_key, $conexion?->api_secret]);
        $this->assertNotNull($conexion->verificada_at);
    }

    public function test_desconectar_borra_las_credenciales_y_conserva_la_empresa(): void
    {
        $this->conectar();
        $empresa = Empresa::principal();
        $ruta = "/configuracion/empresas/{$empresa->id}/facturacion/desconectar";

        $this->post($ruta)->assertSessionHasErrors('confirmado');
        $this->post($ruta, ['confirmado' => true])->assertInertiaFlash('toast.type', 'success');

        $conexion = ConexionFacturacion::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->assertTrue($conexion->desconectada());
        $this->assertNull($conexion->verificada_at);
        $this->assertNull(ConexionFacturacion::deEmpresa($empresa->id));
        $this->assertModelExists($empresa);
        $this->assertTrue($empresa->refresh()->activa);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::ConexionDesconectada->value, 'entidad_id' => $conexion->id]);
        Http::assertNothingSent();

        $this->get("/configuracion/empresas/{$empresa->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('conexion.estado', 'desconectada')
            ->where('conexion.api_key', null)
            ->where('conexion.api_secret', null));

        // Dos veces no: ya no hay qué desconectar, ni qué probar.
        $this->post($ruta, ['confirmado' => true])->assertInertiaFlash('toast.type', 'error');
        $this->post("/configuracion/empresas/{$empresa->id}/facturacion/probar")->assertInertiaFlash('toast.type', 'error');

        // Para volver a conectarla se piden credenciales nuevas.
        $this->put("/configuracion/empresas/{$empresa->id}/facturacion/conexion", ['base_url' => self::API, 'entorno' => 'beta'])
            ->assertSessionHasErrors(['api_key', 'api_secret']);
    }

    public function test_con_una_sola_empresa_empieza_con_otra_solo_tras_desconectarla(): void
    {
        config(['bodega.multiempresa' => false]);
        $this->conectar();
        $anterior = Empresa::principal();
        $sucursalAnterior = $anterior->sucursales()->firstOrFail();
        $datos = [...$this->datos(self::RUC_B), 'sucursal_nombre' => 'Tienda nueva', 'confirmado' => true];

        $this->get("/configuracion/empresas/{$anterior->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('reemplazable', false));
        $this->post('/configuracion/empresas/reemplazar', $datos)->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('empresas', 1);

        $this->post("/configuracion/empresas/{$anterior->id}/facturacion/desconectar", ['confirmado' => true]);
        $this->get("/configuracion/empresas/{$anterior->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('reemplazable', true));

        $this->post('/configuracion/empresas/reemplazar', [...$datos, 'confirmado' => false])->assertSessionHasErrors('confirmado');
        $this->post('/configuracion/empresas/reemplazar', [...$datos, 'sucursal_nombre' => $sucursalAnterior->nombre])->assertSessionHasErrors('sucursal_nombre');

        $nueva = Empresa::query()->where('ruc', self::RUC_B)->first();
        $this->assertNull($nueva);

        $respuesta = $this->post('/configuracion/empresas/reemplazar', $datos);
        $nueva = Empresa::query()->where('ruc', self::RUC_B)->firstOrFail();
        $respuesta->assertRedirect("/configuracion/empresas/{$nueva->id}");

        $this->assertTrue($nueva->activa);
        $this->assertSame(['Tienda nueva'], $nueva->sucursales()->where('activa', true)->pluck('nombre')->all());
        $this->assertFalse($anterior->refresh()->activa);
        $this->assertFalse($sucursalAnterior->refresh()->activa);
        $this->assertTrue(ConexionFacturacion::query()->where('empresa_id', $anterior->id)->firstOrFail()->desconectada());
        $this->get('/configuracion/empresas')->assertRedirect("/configuracion/empresas/{$nueva->id}");
        $this->get("/configuracion/empresas/{$nueva->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('reemplazable', false));
        Http::assertNothingSent();
    }

    public function test_la_sucursal_principal_sin_direccion_toma_el_domicilio_fiscal(): void
    {
        $empresa = Empresa::principal();
        $principal = $empresa->sucursales()->where('cod_local', Sucursal::COD_PRINCIPAL)->firstOrFail();
        $principal->forceFill(['direccion' => null, 'ubigeo' => null])->save();

        $this->put("/configuracion/empresas/{$empresa->id}", $this->datos(self::RUC))->assertSessionHasNoErrors();
        $this->assertSame(['Av. Lima 1', '150101'], [$principal->refresh()->direccion, $principal->ubigeo]);

        // Lo que ya escribieron en la sucursal no se pisa.
        $principal->forceFill(['direccion' => 'Jr. Propio 5', 'ubigeo' => '150116'])->save();
        $this->put("/configuracion/empresas/{$empresa->id}", [...$this->datos(self::RUC), 'direccion' => 'Av. Otra 9'])->assertSessionHasNoErrors();
        $this->assertSame(['Jr. Propio 5', '150116'], [$principal->refresh()->direccion, $principal->ubigeo]);
    }

    public function test_la_clave_sol_y_los_datos_impresos_solo_viajan_a_la_api(): void
    {
        $this->conectar();
        Http::fake(['*/empresa' => Http::response(['estado' => 'exito', 'datos' => ['ruc' => self::RUC, 'entorno' => 'beta']])]);
        $base = '/configuracion/empresas/'.Empresa::principal()->id.'/facturacion';

        $this->put("{$base}/sunat", ['sol_user' => 'USUARIO1', 'sol_pass' => 'nueva-clave-sol'])->assertInertiaFlash('toast.type', 'success');
        $this->put("{$base}/impresos", [
            'telefonos' => ['999888777'], 'emails' => [], 'billeteras_digitales' => [['tipo' => 'yape', 'numero' => '999888777']],
            'cuentas_bancarias' => [['banco' => 'BCP', 'tipo_cuenta' => 'Ahorros', 'moneda' => 'PEN', 'numero' => '191-1']],
            'mensaje_agradecimiento' => 'Gracias por su compra',
        ])->assertInertiaFlash('toast.type', 'success');
        $this->put("{$base}/impresos", ['telefonos' => ['1', '2', '3', '4', '5', '6'], 'emails' => [], 'cuentas_bancarias' => [], 'billeteras_digitales' => []])
            ->assertSessionHasErrors('telefonos');

        Http::assertSent(fn (Request $peticion) => $peticion->method() === 'PUT' && ($peticion->data()['sol_pass'] ?? null) === 'nueva-clave-sol');
        Http::assertSent(fn (Request $peticion) => $peticion->method() === 'PUT' && ($peticion->data()['telefonos'] ?? null) === ['999888777'] && ($peticion->data()['emails'] ?? null) === []);
        $this->assertStringNotContainsString('nueva-clave-sol', (string) json_encode(ApiLog::query()->pluck('solicitud')));
        $this->assertStringNotContainsString('nueva-clave-sol', (string) json_encode(DB::table('auditorias')->get()));
    }

    public function test_sucursales_y_series_se_llevan_a_la_api_y_protegen_su_historia(): void
    {
        $api = ApiSunatFalsa::activar();
        $principal = Sucursal::query()->where('cod_local', '0000')->firstOrFail();
        $principal->update(['direccion' => 'Av. 1', 'ubigeo' => '150101']);
        ApiSunatFalsa::series($principal);

        $this->put("/configuracion/sucursales/{$principal->id}", [...$this->datosSucursal($principal), 'nombre' => 'Central'])->assertInertiaFlash('toast.type', 'success');
        $this->assertContains(['PUT', "/sucursales/{$principal->id}"], array_map(fn (array $cambio): array => [$cambio['metodo'], $cambio['ruta']], $api->cambios));

        $boleta = Serie::query()->where('serie', 'B001')->firstOrFail();
        $this->put("/configuracion/series/{$boleta->id}", [...$this->datosSerie($boleta), 'activa' => false])->assertInertiaFlash('toast.type', 'success');
        $this->assertContains(['metodo' => 'PUT', 'ruta' => "/series/{$boleta->id}", 'datos' => ['activo' => false]], $api->cambios);
        $this->assertNotNull($boleta->refresh()->sincronizada_at);

        $factura = Serie::query()->where('serie', 'F001')->firstOrFail();
        $this->delete("/configuracion/series/{$factura->id}")->assertInertiaFlash('toast.type', 'success');
        $this->assertModelMissing($factura);

        $this->post('/configuracion/sucursales', ['empresa_id' => $principal->empresa_id, 'nombre' => 'Norte', 'cod_local' => '0001', 'direccion' => 'Av. 2', 'ubigeo' => '150102', 'activa' => true])
            ->assertInertiaFlash('toast.type', 'success');
        $norte = Sucursal::query()->where('nombre', 'Norte')->firstOrFail();
        $this->assertContains('POST', array_column(array_filter($api->cambios, fn (array $cambio): bool => str_ends_with($cambio['ruta'], '/sucursales')), 'metodo'));

        $this->delete("/configuracion/sucursales/{$principal->id}")->assertInertiaFlash('toast.type', 'error');
        $this->delete("/configuracion/sucursales/{$norte->id}")->assertInertiaFlash('toast.type', 'success');
        $this->assertModelMissing($norte);
        $this->assertContains(['DELETE', "/sucursales/{$norte->id}"], array_map(fn (array $cambio): array => [$cambio['metodo'], $cambio['ruta']], $api->cambios));
    }

    /** @return array<string, mixed> */
    private function datos(string $ruc): array
    {
        return [
            'ruc' => $ruc, 'razon_social' => "EMPRESA {$ruc} SAC", 'nombre_comercial' => null, 'direccion' => 'Av. Lima 1', 'ubigeo' => '150101',
            'departamento' => 'Lima', 'provincia' => 'Lima', 'distrito' => 'Lima', 'telefono' => null, 'email' => null,
        ];
    }

    private function empresa(string $ruc, bool $sucursal): Empresa
    {
        $empresa = Empresa::query()->create($this->datos($ruc));

        if ($sucursal) {
            $empresa->sucursales()->create(['nombre' => "Local {$empresa->id}", 'cod_local' => '0000', 'direccion' => 'Av. 1', 'ubigeo' => '150101']);
        }

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function datosSucursal(Sucursal $sucursal): array
    {
        return $sucursal->only(['empresa_id', 'nombre', 'cod_local', 'direccion', 'ubigeo', 'telefono', 'activa']);
    }

    /** @return array<string, mixed> */
    private function datosSerie(Serie $serie): array
    {
        return [
            'sucursal_id' => $serie->sucursal_id, 'tipo_comprobante' => $serie->tipo_comprobante->value, 'serie' => $serie->serie,
            'ultimo_correlativo' => $serie->ultimo_correlativo, 'entorno' => $serie->entorno->value, 'activa' => $serie->activa,
        ];
    }

    private function conectar(): void
    {
        Empresa::principal()->update(['ruc' => self::RUC]);
        (new ConexionFacturacion)->forceFill([
            'empresa_id' => Empresa::principal()->id, 'base_url' => self::API, 'api_key' => 'clave-vieja', 'api_secret' => 'secreto-viejo',
            'entorno' => Entorno::Beta, 'verificada_at' => now(),
        ])->save();
    }
}
