<?php

namespace App\Modules\Facturacion\Enums;

/**
 * Por emitir: guardada, todavía sin respuesta de la API (o sin saber si la
 * recibió: se repite con la misma clave). Enviada: la API la tiene y espera
 * a SUNAT. Datos por corregir: la API la rechazó antes de crearla.
 */
enum EstadoGuia: string
{
    case PorEmitir = 'por_emitir';
    case Enviada = 'enviada';
    case Aceptada = 'aceptada';
    case Rechazada = 'rechazada';
    case ErrorDatos = 'error_datos';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorEmitir => 'Por emitir',
            self::Enviada => 'Esperando a SUNAT',
            self::Aceptada => 'Aceptada por SUNAT',
            self::Rechazada => 'Rechazada por SUNAT',
            self::ErrorDatos => 'Datos por corregir',
        };
    }

    /** El sistema sigue intentando o consultando por su cuenta. */
    public function enProceso(): bool
    {
        return in_array($this, [self::PorEmitir, self::Enviada], true);
    }

    /** Ocupa el traslado: no se puede emitir otra guía para él. */
    public function vigente(): bool
    {
        return $this !== self::Rechazada;
    }
}
