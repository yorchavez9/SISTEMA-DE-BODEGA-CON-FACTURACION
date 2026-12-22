<?php

namespace App\Modules\Ventas\Enums;

/** «Vencida» no se guarda: es una vigente cuya fecha ya pasó. */
enum EstadoCotizacion: string
{
    case Vigente = 'vigente';
    case Aceptada = 'aceptada';
    case Anulada = 'anulada';
}
