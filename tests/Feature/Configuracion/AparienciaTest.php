<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AparienciaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_el_nombre_se_cambia_y_vacio_vuelve_al_original(): void
    {
        $this->put('/configuracion/apariencia/nombre', ['nombre' => '  Minimarket Rosita '])->assertInertiaFlash('toast.type', 'success');

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('name', 'Minimarket Rosita'));
        $this->get('/configuracion/apariencia')->assertSee('<meta name="application-name" content="Minimarket Rosita">', false)
            ->assertSee('Minimarket Rosita</title>', false);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::AparienciaActualizada->value]);

        $this->put('/configuracion/apariencia/nombre', ['nombre' => str_repeat('a', 41)])->assertSessionHasErrors('nombre');
        $this->put('/configuracion/apariencia/nombre', ['nombre' => ''])->assertSessionHasNoErrors();
        $this->assertSame(config('app.name'), Configuracion::marca()['nombre']);
    }

    public function test_logo_e_icono_se_suben_se_sirven_y_se_reemplazan(): void
    {
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('logo.png', 256, 256)])
            ->assertInertiaFlash('toast.type', 'success');
        $this->post('/configuracion/apariencia/icono', ['imagen' => UploadedFile::fake()->image('icono.png', 64, 64)])
            ->assertInertiaFlash('toast.type', 'success');

        $marca = Configuracion::marca();
        Storage::disk('local')->assertExists([$marca['logo'], $marca['icono']]);
        $logo = (string) Configuracion::urlMarca('logo');
        $icono = (string) Configuracion::urlMarca('icono');

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('marca.logo', $logo)->where('marca.icono', $icono));
        $this->get('/dashboard')->assertSee('<link rel="icon" href="'.$icono.'" data-marca>', false);

        // Público: el ingreso los muestra antes de iniciar sesión.
        auth()->logout();
        $this->get($logo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/png');
        $this->get('/login')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('marca.logo', $logo));
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('otro.png', 64, 64)])->assertRedirect('/login');

        // Al reemplazarlo, la dirección cambia y el archivo anterior se borra.
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('nuevo.jpg', 128, 128)])->assertSessionHasNoErrors();
        $this->assertNotSame($logo, Configuracion::urlMarca('logo'));
        Storage::disk('local')->assertMissing($marca['logo']);
        $this->assertSame($marca['icono'], Configuracion::marca()['icono']);

        // Volver al original borra el archivo y la dirección deja de existir.
        $actual = (string) Configuracion::marca()['logo'];
        $this->delete('/configuracion/apariencia/logo')->assertInertiaFlash('toast.type', 'success');
        Storage::disk('local')->assertMissing($actual);
        $this->assertNull(Configuracion::urlMarca('logo'));
        $this->get('/marca/logo')->assertNotFound();
        $this->get('/dashboard')->assertSee('<link rel="icon" href="'.Configuracion::urlMarca('icono').'" data-marca>', false);

        $this->delete('/configuracion/apariencia/icono')->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml" data-marca>', false)->assertDontSee('/marca/icono', false);
        $this->assertSame([], Storage::disk('local')->allFiles('marca'));
    }

    public function test_rechaza_archivos_que_no_son_imagenes_permitidas(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post('/configuracion/apariencia/logo', ['imagen' => $svg])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('enorme.png', 6001, 40)])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('pesado.png', 64, 64)->size(10241)])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/icono', ['imagen' => UploadedFile::fake()->image('icono.gif', 32, 32)])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/icono', ['imagen' => UploadedFile::fake()->image('icono.png', 32, 32)->size(10241)])->assertSessionHasErrors('imagen');
        $this->post('/configuracion/apariencia/otro', ['imagen' => UploadedFile::fake()->image('x.png', 32, 32)])->assertNotFound();

        $this->assertNull(Configuracion::marca()['logo']);
        $this->assertSame([], Storage::disk('local')->allFiles('marca'));
    }

    public function test_un_logo_pesado_se_reduce_y_optimiza_al_subirlo(): void
    {
        $pesado = $this->imagenConRuido(1600, 1200);
        $this->assertGreaterThan(1024 * 1024, $pesado->getSize());

        $this->post('/configuracion/apariencia/logo', ['imagen' => $pesado])->assertSessionHasNoErrors();

        $ruta = (string) Configuracion::marca()['logo'];
        $guardado = Storage::disk('local')->path($ruta);
        [$ancho, $alto, $tipo] = (array) getimagesize($guardado);

        $this->assertStringEndsWith('.png', $ruta);
        $this->assertSame(IMAGETYPE_PNG, $tipo);
        $this->assertSame([512, 384], [$ancho, $alto]);
        $this->assertLessThanOrEqual(1024 * 1024, filesize($guardado));
    }

    public function test_un_icono_pesado_queda_cuadrado_y_liviano(): void
    {
        $this->post('/configuracion/apariencia/icono', ['imagen' => $this->imagenConRuido(1600, 1200)])->assertSessionHasNoErrors();

        $ruta = (string) Configuracion::marca()['icono'];
        $guardado = Storage::disk('local')->path($ruta);
        [$ancho, $alto, $tipo] = (array) getimagesize($guardado);

        $this->assertSame(IMAGETYPE_PNG, $tipo);
        $this->assertSame([128, 128], [$ancho, $alto]);
        $this->assertLessThanOrEqual(256 * 1024, filesize($guardado));
    }

    public function test_el_logo_de_la_empresa_tambien_se_optimiza(): void
    {
        $empresa = Empresa::principal();

        $this->post("/configuracion/empresas/{$empresa->id}/logo", ['logo' => $this->imagenConRuido(2400, 1200)])->assertSessionHasNoErrors();

        $guardado = Storage::disk('local')->path((string) $empresa->refresh()->logo_path);
        [$ancho, $alto, $tipo] = (array) getimagesize($guardado);

        $this->assertSame(IMAGETYPE_PNG, $tipo);
        $this->assertSame([800, 400], [$ancho, $alto]);
        $this->assertLessThanOrEqual(1024 * 1024, filesize($guardado));
    }

    /** Una foto con ruido: así el PNG pesa varios MB, como una imagen real sin optimizar. */
    private function imagenConRuido(int $ancho, int $alto): UploadedFile
    {
        $imagen = imagecreatetruecolor($ancho, $alto);

        for ($y = 0; $y < $alto; $y += 2) {
            for ($x = 0; $x < $ancho; $x += 2) {
                imagefilledrectangle($imagen, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xFFFFFF));
            }
        }

        $ruta = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($imagen, $ruta);
        imagedestroy($imagen);

        return new UploadedFile($ruta, 'Logotipo de Bodega con Carrito.png', 'image/png', test: true);
    }

    public function test_solo_quien_gestiona_la_configuracion_la_cambia(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));

        $this->get('/configuracion/apariencia')->assertForbidden();
        $this->put('/configuracion/apariencia/nombre', ['nombre' => 'X'])->assertForbidden();
        $this->post('/configuracion/apariencia/logo', ['imagen' => UploadedFile::fake()->image('logo.png', 64, 64)])->assertForbidden();
        $this->delete('/configuracion/apariencia/icono')->assertForbidden();
    }
}
