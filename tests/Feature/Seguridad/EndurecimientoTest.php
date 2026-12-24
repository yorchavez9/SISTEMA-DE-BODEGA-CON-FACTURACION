<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Facturacion\Rules\UrlDeApi;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Defensas transversales: cabeceras, acceso y direcciones externas. */
class EndurecimientoTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_pagina_lleva_una_politica_que_solo_deja_correr_los_scripts_propios(): void
    {
        $this->usuarioConRol(RolBase::Administrador);
        $respuesta = $this->get('/login')->assertOk();
        $politica = (string) $respuesta->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([\\w+\\/=-]+)'/", $politica);
        preg_match("/'nonce-([^']+)'/", $politica, $nonce);
        // El script en línea del diseño lleva ese mismo número; ningún otro corre.
        $this->assertStringContainsString("<script nonce=\"{$nonce[1]}\">", (string) $respuesta->getContent());

        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'", "form-action 'self'"] as $regla) {
            $this->assertStringContainsString($regla, $politica);
        }

        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringNotContainsString($nonce[1], (string) $this->get('/login')->headers->get('Content-Security-Policy'), 'El número cambia en cada respuesta.');
    }

    public function test_con_las_pantallas_compiladas_cada_script_lleva_el_numero_de_la_politica(): void
    {
        // Como en producción: sin el servidor de desarrollo de Vite.
        Vite::useHotFile(storage_path('framework/sin-vite-en-vivo'));
        $this->usuarioConRol(RolBase::Administrador);

        $respuesta = $this->get('/login')->assertOk();
        preg_match("/'nonce-([^']+)'/", (string) $respuesta->headers->get('Content-Security-Policy'), $nonce);
        preg_match_all('/<script\b[^>]*>/', (string) $respuesta->getContent(), $scripts);

        $this->assertStringNotContainsString('http:', (string) $respuesta->headers->get('Content-Security-Policy'));

        foreach ($scripts[0] as $etiqueta) {
            // Los datos de la página van como JSON: no se ejecutan.
            if (! str_contains($etiqueta, 'application/json')) {
                $this->assertStringContainsString("nonce=\"{$nonce[1]}\"", $etiqueta);
            }
        }
    }

    public function test_la_cookie_de_apariencia_no_llega_al_script_si_no_es_un_valor_conocido(): void
    {
        $this->usuarioConRol(RolBase::Administrador);

        $contenido = (string) $this->withUnencryptedCookie('appearance', "dark';alert(1);//")->get('/login')->getContent();

        $this->assertStringNotContainsString('alert(1)', $contenido);
        $this->assertStringContainsString("const appearance = 'system';", $contenido);
    }

    public function test_pedir_un_enlace_no_revela_si_el_correo_tiene_cuenta(): void
    {
        Notification::fake();
        $usuario = User::factory()->create();

        $existe = $this->post('/forgot-password', ['email' => $usuario->email]);
        $noExiste = $this->post('/forgot-password', ['email' => 'nadie@bodega.pe']);

        $existe->assertSessionHasNoErrors()->assertSessionHas('status');
        $noExiste->assertSessionHasNoErrors()->assertSessionHas('status', session('status'));
        $this->assertSame($existe->getStatusCode(), $noExiste->getStatusCode());
    }

    public function test_probar_muchos_correos_desde_un_mismo_equipo_se_frena(): void
    {
        User::factory()->create();

        foreach (range(1, 20) as $intento) {
            $this->post('/login', ['email' => "prueba{$intento}@bodega.pe", 'password' => 'incorrecta']);
        }

        $this->post('/login', ['email' => 'otra@bodega.pe', 'password' => 'incorrecta'])->assertTooManyRequests();
    }

    public function test_el_inicio_recuerda_al_administrador_activar_la_verificacion_en_dos_pasos(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sin_doble_factor', true));
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sin_doble_factor', false));
        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sin_doble_factor', false));
    }

    public function test_la_api_de_facturacion_solo_puede_estar_en_internet(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->assertSame('93.184.216.34', UrlDeApi::ipPublica('https://93.184.216.34/api/v1'));

        foreach ([
            'http://93.184.216.34', 'https://127.0.0.1', 'https://10.0.0.5', 'https://169.254.169.254',
            'https://100.64.0.1', 'https://198.18.0.1', 'https://[::1]', 'https://usuario@93.184.216.34',
            'https://93.184.216.34/?x=1', 'https://localhost',
        ] as $url) {
            $this->assertFalse(UrlDeApi::esSegura($url), $url);
        }
    }
}
