<?php

namespace App\Modules\Catalogo\Enums;

/** Tamaños de etiqueta comunes: rollos para impresora térmica y hoja A4 adhesiva. */
enum FormatoEtiqueta: string
{
    case Rollo50x25 = 'rollo-50x25';
    case Rollo40x30 = 'rollo-40x30';
    case Rollo60x40 = 'rollo-60x40';
    case HojaA4 = 'a4-3x8';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Rollo50x25 => 'Rollo de 50 × 25 mm',
            self::Rollo40x30 => 'Rollo de 40 × 30 mm',
            self::Rollo60x40 => 'Rollo de 60 × 40 mm',
            self::HojaA4 => 'Hoja A4 de 24 (70 × 37 mm)',
        };
    }

    public function ancho(): float
    {
        return match ($this) {
            self::Rollo50x25 => 50,
            self::Rollo40x30 => 40,
            self::Rollo60x40 => 60,
            self::HojaA4 => 70,
        };
    }

    public function alto(): float
    {
        return match ($this) {
            self::Rollo50x25 => 25,
            self::Rollo40x30 => 30,
            self::Rollo60x40 => 40,
            self::HojaA4 => 37,
        };
    }

    public function esHoja(): bool
    {
        return $this === self::HojaA4;
    }

    /** Alto de las barras: lo que queda tras el nombre, el precio y el código escrito. */
    public function altoBarras(bool $conPrecio): float
    {
        return max(7, $this->alto() - ($conPrecio ? 17 : 12));
    }
}
