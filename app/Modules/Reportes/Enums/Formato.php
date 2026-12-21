<?php

namespace App\Modules\Reportes\Enums;

enum Formato: string
{
    case Texto = 'texto';
    case Entero = 'entero';
    case Cantidad = 'cantidad';
    case Dinero = 'dinero';
    case Porcentaje = 'porcentaje';
    case Dia = 'dia';
    case Mes = 'mes';
    case FechaHora = 'fecha_hora';

    public function numerico(): bool
    {
        return in_array($this, [self::Entero, self::Cantidad, self::Dinero, self::Porcentaje], true);
    }
}
