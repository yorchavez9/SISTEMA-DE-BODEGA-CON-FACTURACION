<?php

namespace App\Modules\Ventas\Enums;

enum CanalRecordatorio: string
{
    case Whatsapp = 'whatsapp';
    case Copiado = 'copiado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Whatsapp => 'por WhatsApp',
            self::Copiado => 'mensaje copiado',
        };
    }
}
