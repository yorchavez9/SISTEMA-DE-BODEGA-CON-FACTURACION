<?php

namespace App\Modules\Facturacion\Enums;

/** Cómo se informa a SUNAT una devolución. El dinero y el stock ya se movieron. */
enum TramiteDevolucion: string
{
    /** Espera a que SUNAT acepte el comprobante de la venta. */
    case Pendiente = 'pendiente';
    case Anulacion = 'anulacion';
    case Nota = 'nota';
    /** La anulación no se logró: falta emitir una nota de crédito. */
    case Fallido = 'fallido';
}
