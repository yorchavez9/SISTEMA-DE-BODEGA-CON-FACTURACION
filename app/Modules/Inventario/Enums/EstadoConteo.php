<?php

namespace App\Modules\Inventario\Enums;

enum EstadoConteo: string
{
    case Abierto = 'abierto';
    case Aplicado = 'aplicado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierto => 'En curso',
            self::Aplicado => 'Aplicado',
            self::Cancelado => 'Cancelado',
        };
    }
}
