<?php

namespace Tests\Feature\Terceros;

use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TercerosTest extends TestCase
{
    use RefreshDatabase;

    private const string RUC = '20100070970';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    /** @return array<string, array{string, string, bool}> */
    public static function documentos(): array
    {
        return [
            'DNI con cero inicial' => ['1', '01234567', true],
            'DNI corto' => ['1', '1234567', false],
            'DNI con letras' => ['1', '1234567A', false],
            'RUC' => ['6', self::RUC, true],
            'RUC con verificador errado' => ['6', '20100070971', false],
            'Carnet en minúsculas' => ['4', 'ab123456', true],
            'Pasaporte con espacios' => ['7', 'AB 1234', false],
            'Tipo desconocido' => ['9', '12345678', false],
            'Tipo sin número' => ['1', '', false],
        ];
    }

    #[DataProvider('documentos')]
    public function test_valida_el_documento_en_clientes_y_proveedores(string $tipo, string $numero, bool $valido): void
    {
        foreach (['clientes', 'proveedores'] as $registro) {
            $respuesta = $this->post("/{$registro}", $this->datos(['tipo_doc' => $tipo, 'num_doc' => $numero]));

            if ($valido) {
                $respuesta->assertSessionHasNoErrors();
                $this->assertDatabaseHas($registro, ['num_doc' => strtoupper($numero)]);
            } else {
                $respuesta->assertSessionHasErrors();
                $this->assertDatabaseCount($registro, 0);
            }
        }
    }

    public function test_el_documento_no_se_repite_y_puede_faltar(): void
    {
        $dni = ['tipo_doc' => '1', 'num_doc' => '12345678'];
        $this->post('/clientes', $this->datos($dni))->assertSessionHasNoErrors();
        $this->post('/clientes', $this->datos($dni))->assertSessionHasErrors('num_doc');
        $this->put('/clientes/'.Cliente::query()->value('id'), $this->datos([...$dni, 'nombre' => 'Otro nombre']))->assertSessionHasNoErrors();

        $this->post('/clientes', $this->datos())->assertSessionHasNoErrors();
        $this->post('/clientes', $this->datos(['num_doc' => '999']))->assertSessionHasNoErrors();
        $this->assertSame(2, Cliente::query()->whereNull('num_doc')->count());

        $this->get('/clientes?buscar=1234')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->has('clientes.data', 1)->where('clientes.data.0.nombre', 'Otro nombre'));
    }

    public function test_solo_quien_autoriza_credito_cambia_el_limite(): void
    {
        $this->post('/clientes', $this->datos(['limite_credito' => '-1']))->assertSessionHasErrors('limite_credito');
        $this->post('/clientes', $this->datos(['limite_credito' => '50']))->assertSessionHasNoErrors();
        $cliente = Cliente::query()->firstOrFail();

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->put("/clientes/{$cliente->id}", $this->datos(['nombre' => 'Ana Ruiz', 'limite_credito' => '5000']))->assertSessionHasNoErrors();
        $this->post('/clientes', $this->datos(['nombre' => 'Nuevo', 'limite_credito' => '5000']))->assertSessionHasNoErrors();

        $this->assertSame(['Ana Ruiz', '50.00'], [$cliente->refresh()->nombre, $cliente->limite_credito]);
        $this->assertSame('0.00', Cliente::query()->where('nombre', 'Nuevo')->value('limite_credito'));
        $this->post('/proveedores', $this->datos())->assertForbidden();
        $this->postJson('/proveedores/consultar')->assertForbidden();
    }

    public function test_la_consulta_completa_dni_y_ruc_sin_exponer_datos_de_mas(): void
    {
        ConexionDocumentos::create(['token' => 'token-privado']);
        Http::fake([
            '*/dni/01234567*' => Http::response(['dni' => '01234567', 'nombres' => 'ANA', 'apellidoPaterno' => 'RUIZ', 'apellidoMaterno' => 'SOTO', 'codVerifica' => '3']),
            '*/ruc/*' => Http::response(['ruc' => self::RUC, 'razonSocial' => 'EMPRESA SA', 'direccion' => '-', 'estado' => 'ACTIVO', 'condicion' => 'NO HABIDO', 'capital' => '1']),
        ]);

        $this->postJson('/clientes/consultar', ['tipo_doc' => '1', 'num_doc' => '01234567'])
            ->assertOk()->assertExactJson(['registrado' => null, 'nombre' => 'ANA RUIZ SOTO', 'direccion' => null, 'advertencia' => null]);
        $this->postJson('/proveedores/consultar', ['tipo_doc' => '6', 'num_doc' => self::RUC])
            ->assertExactJson(['registrado' => null, 'nombre' => 'EMPRESA SA', 'direccion' => null, 'advertencia' => 'SUNAT muestra este RUC como NO HABIDO.']);

        Http::assertSent(fn (Request $peticion): bool => $peticion['token'] === 'token-privado');
    }

    public function test_no_gasta_cupo_si_ya_esta_registrado_o_el_numero_no_vale(): void
    {
        ConexionDocumentos::create(['token' => 'abc']);
        Http::fake();
        Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => self::RUC, 'nombre' => 'EMPRESA SA']);

        $this->postJson('/proveedores/consultar', ['tipo_doc' => '6', 'num_doc' => self::RUC])->assertExactJson(['registrado' => 'EMPRESA SA']);
        $this->postJson('/clientes/consultar', ['tipo_doc' => '6', 'num_doc' => '20100070971'])->assertJsonValidationErrors('num_doc');
        $this->postJson('/clientes/consultar', ['tipo_doc' => '7', 'num_doc' => 'AB12345'])->assertJsonValidationErrors('tipo_doc');

        Http::assertNothingSent();
    }

    public function test_si_la_consulta_falla_se_avisa_y_el_alta_manual_funciona(): void
    {
        $dni = ['tipo_doc' => '1', 'num_doc' => '12345678'];
        $this->postJson('/clientes/consultar', $dni)->assertUnprocessable()->assertJsonPath('errors.general.0', 'La consulta de DNI y RUC no está configurada.');

        ConexionDocumentos::create(['token' => 'token-privado']);
        $caso = 0;
        Http::fake(function (Request $peticion) use (&$caso) {
            return match ($caso++) {
                0 => Http::response(['success' => false, 'message' => 'No se encontraron resultados.']),
                1 => Http::response(['status' => 'error'], 401),
                default => throw new ConnectionException('cURL error 28 for '.$peticion->url()),
            };
        });

        foreach (['no devolvió datos', 'rechazó el token', 'no respondió'] as $mensaje) {
            $respuesta = $this->postJson('/clientes/consultar', $dni)->assertUnprocessable();
            $this->assertStringContainsString($mensaje, $respuesta->json('message'));
            $this->assertStringNotContainsString('token-privado', (string) $respuesta->getContent());
        }

        $this->post('/clientes', $this->datos($dni))->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return ['tipo_doc' => '', 'num_doc' => '', 'nombre' => 'Vecina', 'telefono' => '', 'activo' => true, 'limite_credito' => '0', ...$cambios];
    }
}
