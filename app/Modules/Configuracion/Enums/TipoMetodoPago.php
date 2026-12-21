<?php

namespace App\Modules\Configuracion\Enums;

/** Solo `Efectivo` suma al dinero que debe haber en la caja. */
enum TipoMetodoPago: string
{
    case Efectivo = 'efectivo';
    case Billetera = 'billetera';
    case Tarjeta = 'tarjeta';
    case Transferencia = 'transferencia';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Billetera => 'Billetera digital',
            self::Tarjeta => 'Tarjeta',
            self::Transferencia => 'Transferencia bancaria',
        };
    }
}
