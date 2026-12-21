<?php

namespace App\Modules\Configuracion\Enums;

/** Los valores son los que acepta la API de facturación en `tax_regime`. */
enum Regimen: string
{
    case General = 'general';
    case Especial = 'rer';
    case Mype = 'mype';
    case NuevoRus = 'rus';

    public function etiqueta(): string
    {
        return match ($this) {
            self::General => 'Régimen General',
            self::Especial => 'Régimen Especial (RER)',
            self::Mype => 'Régimen MYPE Tributario',
            self::NuevoRus => 'Nuevo RUS',
        };
    }
}
