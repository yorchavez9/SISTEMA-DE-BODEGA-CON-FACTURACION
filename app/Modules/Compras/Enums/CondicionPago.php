<?php

namespace App\Modules\Compras\Enums;

enum CondicionPago: string
{
    case Contado = 'contado';
    case Credito = 'credito';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Contado => 'Al contado',
            self::Credito => 'Al crédito',
        };
    }
}
