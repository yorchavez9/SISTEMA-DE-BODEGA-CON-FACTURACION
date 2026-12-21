<?php

namespace App\Modules\Inventario\Enums;

enum TipoMovimiento: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Ajuste = 'ajuste';
    case TransferenciaEnviada = 'transferencia_enviada';
    case TransferenciaRecibida = 'transferencia_recibida';
    case TransferenciaAnulada = 'transferencia_anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste por conteo',
            self::TransferenciaEnviada => 'Transferencia enviada',
            self::TransferenciaRecibida => 'Transferencia recibida',
            self::TransferenciaAnulada => 'Transferencia anulada',
        };
    }
}
