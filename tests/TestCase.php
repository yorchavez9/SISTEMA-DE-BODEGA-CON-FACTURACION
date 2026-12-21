<?php

namespace Tests;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Con `composer dev` encendido, las páginas se pedirían al servidor de Vite.
        config(['inertia.ssr.enabled' => false]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function usuarioConRol(RolBase|string $rol): User
    {
        app(SincronizarPermisos::class)->ejecutar();

        $usuario = User::factory()->create()->assignRole($rol instanceof RolBase ? $rol->value : $rol);
        $usuario->sucursales()->attach(Sucursal::query()->where('cod_local', Sucursal::COD_PRINCIPAL)->value('id'));

        return $usuario;
    }

    /** @return list<Permiso> */
    protected function permisosIniciales(RolBase $rol): array
    {
        return array_values(array_filter(Permiso::cases(), fn (Permiso $permiso): bool => in_array($rol, $permiso->rolesIniciales(), true)));
    }

    /** Usuario con un rol propio que solo tiene los permisos indicados. */
    protected function usuarioConPermisos(Permiso ...$permisos): User
    {
        app(SincronizarPermisos::class)->ejecutar();

        $rol = Role::create(['name' => 'Rol '.uniqid(), 'guard_name' => 'web']);
        $rol->syncPermissions(array_column($permisos, 'value'));

        return $this->usuarioConRol($rol->name);
    }
}
