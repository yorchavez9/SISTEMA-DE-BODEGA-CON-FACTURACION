<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Seguridad\Enums\RolBase;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UsuariosDePruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PrimerAccesoTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function datos(): array
    {
        return ['name' => 'Dueña', 'email' => 'DUENA@Bodega.pe', 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'];
    }

    public function test_sin_usuarios_el_login_lleva_al_registro_del_administrador(): void
    {
        $this->assertDatabaseCount('users', 0);

        $this->get('/login')->assertRedirect('/registro');
        $this->get('/registro')->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('auth/registro')->has('requisitos'));
    }

    public function test_una_instalacion_nueva_empieza_por_el_registro_del_administrador(): void
    {
        // Incluso en desarrollo: db:seed ya no crea usuarios de prueba.
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
        $this->get('/login')->assertRedirect('/registro');

        $this->post('/registro', $this->datos())->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->get('/registro')->assertRedirect('/login');
        $this->post('/registro', [...$this->datos(), 'email' => 'otro@bodega.pe'])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_los_usuarios_de_prueba_solo_se_crean_si_se_piden_y_en_desarrollo(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--class' => UsuariosDePruebaSeeder::class, '--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('users', 0);

        $this->app['env'] = 'local';
        $this->seed(UsuariosDePruebaSeeder::class);
        $this->assertTrue(User::query()->where('email', 'admin@bodega.test')->sole()->hasRole(RolBase::Administrador->value));
        $this->get('/registro')->assertRedirect('/login');
    }

    public function test_el_primer_registro_crea_al_administrador_y_entra(): void
    {
        $this->post('/registro', $this->datos())->assertRedirect('/dashboard');

        $usuario = User::query()->sole();
        $this->assertSame('duena@bodega.pe', $usuario->email);
        $this->assertTrue($usuario->activo);
        $this->assertTrue($usuario->hasRole(RolBase::Administrador->value));
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_con_un_usuario_el_registro_queda_cerrado(): void
    {
        User::factory()->create();

        $this->get('/login')->assertOk();
        $this->get('/registro')->assertRedirect('/login');
        $this->post('/registro', $this->datos())->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_valida_los_datos_del_administrador(): void
    {
        $this->post('/registro', [...$this->datos(), 'password_confirmation' => 'otra'])->assertSessionHasErrors('password');
        $this->post('/registro', [...$this->datos(), 'email' => 'no-es-correo'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }
}
