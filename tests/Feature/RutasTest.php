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
    private const array PUBLICAS = ['marca/{tipo}'];

    public function test_ninguna_ruta_queda_sin_permiso(): void
    {
        $revisadas = 0;

        foreach (Route::getRoutes()->getRoutes() as $ruta) {
            if (! $this->esPropia($ruta)) {
                continue;
            }

            if (in_array($ruta->uri(), self::PUBLICAS, true)) {
                $this->assertSame(['GET', 'HEAD'], $ruta->methods(), "{$ruta->uri()} es pública: solo puede leerse.");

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
