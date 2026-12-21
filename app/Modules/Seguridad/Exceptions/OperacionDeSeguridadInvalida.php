<?php

namespace App\Modules\Seguridad\Exceptions;

use App\Exceptions\ErrorDeNegocio;

class OperacionDeSeguridadInvalida extends ErrorDeNegocio
{
    public static function sinAdministradores(): self
    {
        return new self('Debe quedar al menos un administrador activo.');
    }

    public static function cambioPropio(): self
    {
        return new self('No puedes desactivarte ni cambiar tu propio rol.');
    }

    public static function rolProtegido(string $rol): self
    {
        return new self("El rol {$rol} no se puede modificar de esa forma.");
    }

    public static function rolEnUso(): self
    {
        return new self('El rol tiene usuarios asignados. Cámbialos de rol antes de eliminarlo.');
    }
}
