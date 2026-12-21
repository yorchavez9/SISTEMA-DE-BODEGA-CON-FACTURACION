<?php

namespace App\Modules\Catalogo\Enums;

/**
 * Tratamiento tributario del producto (catálogo 07 de SUNAT). Los códigos de
 * operaciones gratuitas dependen de cada venta, no del producto.
 */
enum AfectacionIgv: string
{
    case Gravado = '10';
    case Ivap = '17';
    case Exonerado = '20';
    case Inafecto = '30';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Gravado => 'Gravado (paga IGV)',
            self::Ivap => 'IVAP (arroz pilado)',
            self::Exonerado => 'Exonerado',
            self::Inafecto => 'Inafecto',
        };
    }
}
