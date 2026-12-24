<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use LogicException;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_administrador_crea_un_cajero_que_puede_entrar(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->post('/usuarios', $this->datos(['email' => 'Rosa@Bodega.pe']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/usuarios');

        $rosa = User::query()->where('email', 'rosa@bodega.pe')->firstOrFail();
        $this->assertSame('Cajero', $rosa->rol());

        $registro = Auditoria::query()->where('accion', AccionAuditada::UsuarioCreado)->firstOrFail();
        $this->assertSame('Cajero', $registro->despues['rol'] ?? null);
        $this->assertStringNotContainsString('clave-segura', $registro->toJson());

        $this->post('/logout');
        $this->post('/login', ['email' => 'rosa@bodega.pe', 'password' => 'clave-segura']);
        $this->assertAuthenticatedAs($rosa);
    }

    public function test_el_correo_no_se_repite(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);

        $this->actingAs($admin)->post('/usuarios', $this->datos(['email' => $admin->email]))
            ->assertSessionHasErrors('email');
    }

    public function test_editar_sin_contrasena_la_conserva_y_registra_solo_lo_que_cambio(): void
    {
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $hash = $cajero->password;

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/usuarios/{$cajero->id}", $this->datos([
                'name' => $cajero->name, 'email' => $cajero->email, 'rol' => 'Vendedor',
                'password' => '', 'password_confirmation' => '',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame($hash, $cajero->refresh()->password);

        $registro = Auditoria::query()->where('accion', AccionAuditada::UsuarioActualizado)->firstOrFail();
        $this->assertSame(['rol' => 'Cajero'], $registro->antes);
        $this->assertSame(['rol' => 'Vendedor'], $registro->despues);
    }

    public function test_cambiar_la_contrasena_cierra_las_sesiones_del_usuario(): void
    {
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $cajero->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/usuarios/{$cajero->id}", $this->datos(['name' => $cajero->name, 'email' => $cajero->email]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
        $this->assertTrue(Hash::check('clave-segura', $cajero->refresh()->password));
    }

    public function test_nadie_se_desactiva_ni_cambia_su_propio_rol(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $this->usuarioConRol(RolBase::Administrador);

        foreach ([['activo' => false], ['rol' => 'Cajero']] as $cambio) {
            $this->actingAs($admin)
                ->put("/usuarios/{$admin->id}", $this->datos(['email' => $admin->email, 'rol' => 'Administrador', ...$cambio]))
                ->assertInertiaFlash('toast.type', 'error');
        }

        $admin = User::query()->findOrFail($admin->id);
        $this->assertTrue($admin->activo);
        $this->assertTrue($admin->esAdministrador());
    }

    public function test_quien_gestiona_usuarios_no_alcanza_a_un_administrador(): void
    {
        $encargado = $this->usuarioConPermisos(Permiso::UsuariosGestionar, ...$this->permisosIniciales(RolBase::Cajero));
        $admin = $this->usuarioConRol(RolBase::Administrador);

        $this->actingAs($encargado)->put("/usuarios/{$admin->id}", $this->datos())->assertForbidden();
        $this->post('/usuarios', $this->datos(['rol' => 'Administrador']))->assertSessionHasErrors('rol');
        $this->post('/usuarios', $this->datos())->assertSessionHasNoErrors();
    }

    public function test_quien_gestiona_usuarios_no_asigna_un_rol_con_mas_permisos_que_el_suyo(): void
    {
        $superior = $this->usuarioConPermisos(Permiso::UsuariosGestionar, Permiso::RolesGestionar);

        $this->actingAs($this->usuarioConPermisos(Permiso::UsuariosGestionar))
            ->post('/usuarios', $this->datos(['rol' => $superior->rol()]))
            ->assertSessionHasErrors('rol');

        $this->put("/usuarios/{$superior->id}", $this->datos())->assertForbidden();
    }

    public function test_la_busqueda_trata_los_comodines_como_texto(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);
        User::factory()->create(['name' => 'Ana 100%']);

        $this->actingAs($admin)->get('/usuarios?buscar=%25')
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->has('usuarios.data', 1)
                ->where('usuarios.data.0.nombre', 'Ana 100%'));
    }

    public function test_el_historial_no_se_puede_modificar(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador))->post('/usuarios', $this->datos());

        $this->expectException(LogicException::class);
        Auditoria::query()->firstOrFail()->update(['ip' => '1.1.1.1']);
    }

    public function test_el_historial_filtra_por_accion_y_fecha(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($admin)->post('/usuarios', $this->datos());
        $hoy = now()->format('Y-m-d');

        $this->get("/actividad?accion=usuario.creado&desde={$hoy}&hasta={$hoy}")
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('registros.data', 1));
        $this->get('/actividad?hasta='.now()->subDay()->format('Y-m-d'))
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('registros.data', 0));
    }

    public function test_el_comando_crea_el_primer_administrador(): void
    {
        $this->artisan('seguridad:crear-admin')
            ->expectsQuestion('Nombre', 'Dueña')
            ->expectsQuestion('Correo', 'Duena@bodega.pe')
            ->expectsQuestion('Contraseña', 'clave-segura')
            ->expectsQuestion('Repite la contraseña', 'clave-segura')
            ->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'duena@bodega.pe')->firstOrFail()->esAdministrador());
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public function test_quien_gestiona_usuarios_no_cambia_la_clave_de_un_par_ni_la_suya_desde_aqui(): void
    {
        $permisos = [Permiso::UsuariosGestionar, ...$this->permisosIniciales(RolBase::Cajero)];
        $encargado = $this->usuarioConPermisos(...$permisos);
        $par = $this->usuarioConRol($encargado->rol());

        // Con la clave del otro podría actuar en su nombre.
        $this->actingAs($encargado)->put("/usuarios/{$par->id}", $this->datos(['email' => $par->email, 'rol' => $par->rol()]))->assertForbidden();
        $this->put("/usuarios/{$encargado->id}", $this->datos(['email' => $encargado->email, 'rol' => $encargado->rol()]))->assertForbidden();

        // A quien solo vende sí lo administra; y el administrador, a todos.
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->put("/usuarios/{$cajero->id}", $this->datos(['email' => $cajero->email]))->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/usuarios/{$par->id}", $this->datos(['email' => $par->email, 'rol' => $par->rol()]))->assertSessionHasNoErrors()->assertRedirect();
    }

    private function datos(array $cambios = []): array
    {
        return [
            'name' => 'Rosa Díaz',
            'email' => 'rosa@bodega.pe',
            'rol' => 'Cajero',
            'activo' => true,
            'sucursales' => [Sucursal::query()->value('id')],
            'password' => 'clave-segura',
            'password_confirmation' => 'clave-segura',
            ...$cambios,
        ];
    }
}
