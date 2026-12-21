<?php

namespace App\Modules\Inventario\Enums;

enum EstadoTransferencia: string
{
    case Enviada = 'enviada';
    case Recibida = 'recibida';
    case Anulada = 'anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Enviada => 'En camino',
            self::Recibida => 'Recibida',
            self::Anulada => 'Anulada',
        };
    }
}
