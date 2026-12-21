<?php

namespace App\Modules\Caja\Enums;

enum TipoMovimientoCaja: string
{
    case Venta = 'venta';
    case Abono = 'abono';
    case AbonoAnulado = 'abono_anulado';
    case Reembolso = 'reembolso';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Venta => 'Venta',
            self::Abono => 'Abono de fiado',
            self::AbonoAnulado => 'Abono anulado',
            self::Reembolso => 'Reembolso',
        };
    }
}
