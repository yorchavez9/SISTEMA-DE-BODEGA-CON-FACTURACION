<?php

namespace App\Modules\Seguridad\Policies;

use App\Models\User;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Spatie\Permission\Models\Role;

/**
 * El administrador pasa siempre. Nadie más puede otorgar permisos que no tiene.
 */
class RolePolicy
{
    public function asignar(User $actor, Role $rol): bool
    {
        return $actor->can(Permiso::UsuariosGestionar->value) && $this->estaAlAlcance($actor, $rol);
    }

    public function update(User $actor, Role $rol): bool
    {
        return $actor->can(Permiso::RolesGestionar->value)
            && ! $actor->hasRole($rol)
            && $this->estaAlAlcance($actor, $rol);
    }

    public function delete(User $actor, Role $rol): bool
    {
        return $this->update($actor, $rol);
    }

    private function estaAlAlcance(User $actor, Role $rol): bool
    {
        return $rol->name !== RolBase::Administrador->value
            && $actor->tieneTodos($rol->permissions->pluck('name')->all());
    }
}
