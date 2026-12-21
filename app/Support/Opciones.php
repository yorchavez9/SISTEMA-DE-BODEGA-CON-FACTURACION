<?php

namespace App\Support;

use BackedEnum;

/** Convierte un enum con `etiqueta()` en las opciones de un select. */
class Opciones
{
    /**
     * @param  class-string<BackedEnum>  $enum
     * @return list<array{valor: int|string, etiqueta: string}>
     */
    public static function de(string $enum): array
    {
        return array_map(fn (BackedEnum $caso): array => [
            'valor' => $caso->value,
            'etiqueta' => method_exists($caso, 'etiqueta') ? $caso->etiqueta() : $caso->name,
        ], $enum::cases());
    }
}
