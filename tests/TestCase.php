<?php

namespace Tests;

use App\Models\User;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function usuarioConRol(RolBase|string $rol): User
    {
        app(SincronizarPermisos::class)->ejecutar();

        return User::factory()->create()->assignRole($rol instanceof RolBase ? $rol->value : $rol);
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
