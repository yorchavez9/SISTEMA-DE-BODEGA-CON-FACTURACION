<?php

namespace Tests\Feature;

use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RutasTest extends TestCase
{
    use RefreshDatabase;

    /** Bastan con haber entrado: cada una muestra o cambia solo lo del propio usuario. */
    private const array SIN_PERMISO = ['alertas', 'configuracion', 'dashboard', 'empresa/logo', 'productos/{producto}/imagen', 'settings', 'settings/password', 'settings/profile', 'settings/security', 'sucursal-activa'];

    /** Abiertas a propósito: el ingreso las muestra antes de iniciar sesión. Solo se leen. */
    private const array PUBLICAS = ['marca/{tipo}', 'cpe/{comprobante}'];

    /** El registro del primer administrador: solo sin sesión y con intentos limitados; se cierra al existir un usuario. */
    private const array PRIMER_ACCESO = ['registro'];

    public function test_ninguna_ruta_queda_sin_permiso(): void
    {
        $revisadas = 0;

        foreach (Route::getRoutes()->getRoutes() as $ruta) {
            if (! $this->esPropia($ruta)) {
                continue;
            }

            if (in_array($ruta->uri(), self::PUBLICAS, true)) {
                $this->assertSame(['GET', 'HEAD'], $ruta->methods(), "{$ruta->uri()} es pública: solo puede leerse.");

                if (str_starts_with($ruta->uri(), 'cpe/')) {
                    $this->assertContains('signed', $ruta->gatherMiddleware(), 'El comprobante público exige un enlace firmado.');
                }

                continue;
            }

            if (in_array($ruta->uri(), self::PRIMER_ACCESO, true)) {
                $capas = $ruta->gatherMiddleware();
                $this->assertContains('guest', $capas, "{$ruta->uri()} debe ser solo sin sesión.");

                if (in_array('POST', $ruta->methods(), true)) {
                    $this->assertContains('throttle:5,1', $capas, "{$ruta->uri()} debe limitar los intentos.");
                }

                continue;
            }

            $proteccion = $ruta->gatherMiddleware();
            $this->assertContains('auth', $proteccion, "{$ruta->uri()} se abre sin iniciar sesión.");
            $permisos = array_filter($proteccion, fn (mixed $capa): bool => is_string($capa) && str_starts_with($capa, 'can:'));

            if (! in_array($ruta->uri(), self::SIN_PERMISO, true)) {
                $this->assertCount(1, $permisos, "{$ruta->uri()} no exige un permiso.");
                $this->assertNotNull(Permiso::tryFrom(substr((string) reset($permisos), 4)), "{$ruta->uri()} exige un permiso que no existe.");
            }

            $revisadas++;
        }

        $this->assertGreaterThan(80, $revisadas);
    }

    public function test_las_respuestas_llevan_cabeceras_de_seguridad(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->get('/no-existe')->assertNotFound()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    /** Las del inicio de sesión son de Fortify y tienen sus propias pruebas. */
    private function esPropia(Ruta $ruta): bool
    {
        $accion = $ruta->getActionName();

        return $ruta->uri() !== '/' && (str_starts_with($accion, 'App\\') || in_array($ruta->uri(), self::SIN_PERMISO, true));
    }
}
