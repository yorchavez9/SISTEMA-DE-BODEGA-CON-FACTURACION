<?php

namespace App\Modules\Facturacion\Enums;

enum Entorno: string
{
    case Beta = 'beta';
    case Produccion = 'production';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Beta => 'Pruebas (beta)',
            self::Produccion => 'Producción',
        };
    }
}
