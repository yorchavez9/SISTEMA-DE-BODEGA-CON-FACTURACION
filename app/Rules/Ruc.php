<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** RUC peruano: 11 dígitos, prefijo conocido y dígito verificador correcto. */
class Ruc implements ValidationRule
{
    private const array PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esValido($value)) {
            $fail('El RUC no es válido.');
        }
    }

    public static function esValido(string $ruc): bool
    {
        if (! preg_match('/^(10|15|16|17|20)\d{9}$/D', $ruc)) {
            return false;
        }

        $suma = 0;

        foreach (self::PESOS as $posicion => $peso) {
            $suma += (int) $ruc[$posicion] * $peso;
        }

        return (11 - $suma % 11) % 10 === (int) $ruc[10];
    }
}
