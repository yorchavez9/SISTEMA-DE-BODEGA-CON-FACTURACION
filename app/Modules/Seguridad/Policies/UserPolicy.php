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
            // Los datos propios se cambian en el perfil, que pide la contraseña actual.
            && $actor->isNot($usuario)
            // Entre pares que gestionan usuarios, uno podría cambiarle la contraseña al otro
            // y actuar con su nombre: a quien gestiona usuarios solo lo edita el administrador.
            && ($actor->esAdministrador() || ! in_array(Permiso::UsuariosGestionar->value, $usuario->permisos(), true))
            && $actor->tieneTodos($usuario->permisos());
    }
}
