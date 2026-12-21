<?php

namespace App\Modules\Seguridad\Actions;

use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lleva el catálogo a la base sin alterar lo que el negocio ya configuró: un
 * permiso solo se asigna a sus roles iniciales la primera vez que aparece.
 */
class SincronizarPermisos
{
    public function __construct(private readonly PermissionRegistrar $registro) {}

    public function ejecutar(): void
    {
        $this->registro->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (RolBase::cases() as $rol) {
                Role::query()->firstOrCreate(['name' => $rol->value, 'guard_name' => 'web']);
            }

            foreach (Permiso::cases() as $caso) {
                $permiso = Permission::query()->firstOrCreate(['name' => $caso->value, 'guard_name' => 'web']);

                if ($permiso->wasRecentlyCreated) {
                    foreach ($caso->rolesIniciales() as $rol) {
                        Role::findByName($rol->value, 'web')->givePermissionTo($permiso);
                    }
                }
            }

            Permission::query()->whereNotIn('name', array_column(Permiso::cases(), 'value'))->delete();
        });

        $this->registro->forgetCachedPermissions();
    }
}
