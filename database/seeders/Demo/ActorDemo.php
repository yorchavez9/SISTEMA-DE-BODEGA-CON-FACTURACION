<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Seguridad\Enums\RolBase;
use RuntimeException;

/** Quién figura en el historial como autor de los datos de demostración: el primer administrador. */
final class ActorDemo
{
    public static function obtener(): User
    {
        return User::role(RolBase::Administrador->value)->orderBy('id')->first()
            ?? throw new RuntimeException('Primero crea un usuario administrador: los datos de demostración quedan a su nombre en el historial.');
    }
}
