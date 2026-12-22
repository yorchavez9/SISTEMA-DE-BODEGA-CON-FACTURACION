<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_existe_registro_publico(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_un_usuario_inactivo_no_puede_entrar(): void
    {
        $usuario = User::factory()->create();
        $usuario->forceFill(['activo' => false])->save();

        $this->post('/login', ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.inactivo')]);

        $this->assertGuest();
    }

    public function test_no_se_revela_que_esta_inactivo_sin_la_contrasena_correcta(): void
    {
        $usuario = User::factory()->create();
        $usuario->forceFill(['activo' => false])->save();

        $this->post('/login', ['email' => $usuario->email, 'password' => 'otra'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_una_sesion_abierta_se_cierra_al_desactivar_al_usuario(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario)->get('/dashboard')->assertOk();

        $usuario->forceFill(['activo' => false])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    /** @return array<string, array{string}> */
    public static function rutasRestringidas(): array
    {
        return [
            'usuarios' => ['/usuarios'],
            'roles' => ['/roles'],
            'actividad' => ['/actividad'],
            'empresa' => ['/configuracion/empresas'],
            'sucursales' => ['/configuracion/sucursales'],
            // El proveedor corre antes que la base: la empresa se resuelve en la prueba.
            'empresa_detalle' => ['/configuracion/empresas/{principal}'],
            'cobro' => ['/configuracion/cobro'],
            'tickets' => ['/configuracion/tickets'],
            'fiados' => ['/configuracion/fiados'],
            'conexiones' => ['/configuracion/conexiones'],
            'categorias' => ['/categorias'],
            'transferencias' => ['/transferencias'],
            'proveedores' => ['/proveedores'],
            'compras' => ['/compras'],
        ];
    }

    #[DataProvider('rutasRestringidas')]
    public function test_cajero_y_vendedor_reciben_403_por_url_directa(string $ruta): void
    {
        $ruta = str_replace('{principal}', (string) Empresa::principal()->id, $ruta);
        $this->get($ruta)->assertRedirect('/login');
        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->get($ruta)->assertForbidden();
        $this->actingAs($this->usuarioConRol(RolBase::Vendedor))->get($ruta)->assertForbidden();
        // Con una sola empresa, la lista de empresas lleva directo a ella.
        $this->actingAs($this->usuarioConRol(RolBase::Administrador))->followingRedirects()->get($ruta)->assertOk();
    }

    public function test_el_estado_del_sistema_solo_se_muestra_con_permiso(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('cola', null)->where('auth.permisos', ['pos.usar', 'ventas.cobrar', 'ventas.descontar', 'productos.ver', 'inventario.ver', 'clientes.gestionar']));

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('cola.activa'));
    }

    public function test_se_auditan_el_acceso_y_los_intentos_fallidos(): void
    {
        $usuario = User::factory()->create();

        $this->post('/login', ['email' => $usuario->email, 'password' => 'incorrecta']);
        $this->post('/login', ['email' => $usuario->email, 'password' => 'password']);

        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::SesionFallida->value, 'user_id' => null, 'entidad_nombre' => $usuario->email]);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditada::SesionIniciada->value, 'user_id' => $usuario->id]);
        $this->assertDatabaseMissing('auditorias', ['entidad_nombre' => 'incorrecta']);
    }
}
