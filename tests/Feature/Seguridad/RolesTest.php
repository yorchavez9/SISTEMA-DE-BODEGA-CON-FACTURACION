<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Seguridad\Actions\GuardarUsuario;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Exceptions\OperacionDeSeguridadInvalida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cambiar_los_permisos_de_un_rol_surte_efecto_de_inmediato(): void
    {
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $rol = Role::findByName('Cajero');

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/roles/{$rol->id}", ['nombre' => 'Cajero', 'permisos' => ['actividad.ver']])
            ->assertSessionHasNoErrors();

        $this->actingAs(User::query()->findOrFail($cajero->id))->get('/actividad')->assertOk();
    }

    public function test_sincronizar_no_deshace_lo_que_configuro_el_negocio(): void
    {
        $this->usuarioConRol(RolBase::Cajero);
        Role::findByName('Cajero')->givePermissionTo('actividad.ver');

        app(SincronizarPermisos::class)->ejecutar();

        $this->assertTrue(Role::findByName('Cajero')->hasPermissionTo('actividad.ver'));
    }

    public function test_el_rol_administrador_no_se_modifica_ni_se_elimina(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $rol = Role::findByName('Administrador');

        $this->actingAs($admin)->put("/roles/{$rol->id}", ['nombre' => 'Otro', 'permisos' => []])
            ->assertInertiaFlash('toast.type', 'error');
        $this->delete("/roles/{$rol->id}")->assertInertiaFlash('toast.type', 'error');

        $this->assertDatabaseHas('roles', ['id' => $rol->id, 'name' => 'Administrador']);
    }

    public function test_un_rol_con_usuarios_no_se_elimina(): void
    {
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $almacenero = $this->usuarioConPermisos(Permiso::ActividadVer);
        $rol = Role::findByName((string) $almacenero->rol());

        $this->actingAs($admin)->delete("/roles/{$rol->id}")->assertInertiaFlash('toast.type', 'error');
        $this->assertModelExists($rol);

        $almacenero->syncRoles(['Cajero']);
        $this->delete("/roles/{$rol->id}")->assertInertiaFlash('toast.type', 'success');
        $this->assertModelMissing($rol);
    }

    public function test_nadie_otorga_permisos_que_no_tiene_ni_edita_su_propio_rol(): void
    {
        $encargado = $this->usuarioConPermisos(Permiso::RolesGestionar);
        $propio = Role::findByName((string) $encargado->rol());

        $this->actingAs($encargado)->post('/roles', ['nombre' => 'Trampa', 'permisos' => ['usuarios.gestionar']])
            ->assertSessionHasErrors('permisos.0');
        $this->put("/roles/{$propio->id}", ['nombre' => $propio->name, 'permisos' => []])->assertForbidden();
        $this->post('/roles', ['nombre' => 'Inventado', 'permisos' => ['no.existe']])->assertSessionHasErrors('permisos.0');
    }

    public function test_siempre_queda_un_administrador_activo(): void
    {
        $unico = $this->usuarioConRol(RolBase::Administrador);

        try {
            app(GuardarUsuario::class)->ejecutar(null, [
                'name' => $unico->name, 'email' => $unico->email, 'rol' => 'Cajero', 'activo' => true, 'sucursales' => [],
            ], $unico);
            $this->fail('Se permitió quitar al último administrador.');
        } catch (OperacionDeSeguridadInvalida) {
            $this->assertTrue(User::query()->findOrFail($unico->id)->esAdministrador());
        }
    }
}
