<?php

namespace App\Modules\Seguridad\Policies;

use App\Models\User;
use App\Modules\Seguridad\Enums\Permiso;

/**
 * El administrador pasa siempre. Los demás no pueden tocar a quien tenga más
 * permisos que ellos: cambiar su contraseña equivaldría a obtenerlos.
 */
class UserPolicy
{
    public function update(User $actor, User $usuario): bool
    {
        return $actor->can(Permiso::UsuariosGestionar->value)
            && ! $usuario->esAdministrador()
            && $actor->tieneTodos($usuario->permisos());
    }
}
