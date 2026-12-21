<?php

namespace App\Modules\Facturacion\Enums;

enum TipoFalla
{
    /** No se sabe si la API procesó la petición. */
    case Incierta;
    /** Datos no admitidos: repetirlos igual no sirve. */
    case Datos;
    /** Credenciales, suscripción o cupo: afecta a todos los envíos. */
    case Acceso;
    case Limite;
    case NoExiste;
    case Otra;
}
