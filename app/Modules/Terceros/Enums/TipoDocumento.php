<?php

namespace App\Modules\Terceros\Enums;

/** Documento de identidad (catálogo 06 de SUNAT). */
enum TipoDocumento: string
{
    case Dni = '1';
    case CarnetExtranjeria = '4';
    case Ruc = '6';
    case Pasaporte = '7';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Dni => 'DNI',
            self::CarnetExtranjeria => 'Carnet de extranjería',
            self::Ruc => 'RUC',
            self::Pasaporte => 'Pasaporte',
        };
    }
}
