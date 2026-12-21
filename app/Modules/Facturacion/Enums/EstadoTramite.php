<?php

namespace App\Modules\Facturacion\Enums;

/** Avance de un resumen diario o de una anulación. */
enum EstadoTramite: string
{
    case PorEnviar = 'por_enviar';
    case Enviando = 'enviando';
    case EnProceso = 'en_proceso';
    case Aceptado = 'aceptado';
    case Rechazado = 'rechazado';
    /** La API no lo admitió. */
    case Error = 'error';

    public static function deApi(mixed $estado): self
    {
        return match ($estado) {
            'aceptado' => self::Aceptado,
            'rechazado' => self::Rechazado,
            default => self::EnProceso,
        };
    }

    /** @return list<self> */
    public static function abiertos(): array
    {
        return [self::PorEnviar, self::Enviando, self::EnProceso];
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorEnviar => 'Por enviar',
            self::Enviando => 'Enviando',
            self::EnProceso => 'En proceso',
            self::Aceptado => 'Aceptado',
            self::Rechazado => 'Rechazado',
            self::Error => 'No admitido',
        };
    }
}
