<?php

namespace App\Support;

/** Celulares del Perú: nueve dígitos que empiezan en 9, con o sin el 51 delante. */
final class Celular
{
    /** Número internacional sin signos (51987654321), o null si no es un celular. */
    public static function internacional(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefono) ?? '';

        return match (true) {
            preg_match('/^9\d{8}$/', $digitos) === 1 => '51'.$digitos,
            preg_match('/^519\d{8}$/', $digitos) === 1 => $digitos,
            default => null,
        };
    }
}
