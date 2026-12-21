<?php

namespace App\Modules\Seguridad\Enums;

/**
 * Roles que el sistema crea y que no se pueden eliminar.
 */
enum RolBase: string
{
    case Administrador = 'Administrador';
    case Cajero = 'Cajero';
    case Vendedor = 'Vendedor';
}
