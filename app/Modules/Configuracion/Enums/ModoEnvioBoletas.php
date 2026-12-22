<?php

namespace App\Modules\Configuracion\Enums;

enum ModoEnvioBoletas: string
{
    case Individual = 'individual';
    case Resumen = 'resumen';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Individual => 'Envío individual',
            self::Resumen => 'Resumen diario',
        };
    }
}
