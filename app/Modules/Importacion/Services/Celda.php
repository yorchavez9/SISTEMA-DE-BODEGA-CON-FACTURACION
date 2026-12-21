<?php

namespace App\Modules\Importacion\Services;

use DateTimeInterface;
use Illuminate\Support\Str;

/** Convierte lo que la gente escribe en Excel en lo que esperan las validaciones. */
final class Celda
{
    /** @param  mixed  $valor  Lo que entrega el lector de Excel. */
    public static function texto(mixed $valor): string
    {
        return match (true) {
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            is_bool($valor) => $valor ? 'si' : 'no',
            // Seis decimales: borra el ruido de las fórmulas (0.30000000000000004) sin notación científica.
            is_float($valor) => str_contains($numero = sprintf('%.6F', $valor), '.') ? rtrim(rtrim($numero, '0'), '.') : $numero,
            is_scalar($valor) => Str::squish((string) $valor),
            default => '',
        };
    }

    /** "S/ 1,250.50" → "1250.50" y "8,50" → "8.50". Si no se entiende, vuelve igual y la validación lo rechaza. */
    public static function numero(string $texto): string
    {
        $numero = str_replace(' ', '', (string) preg_replace('/^S\/\.?\s*/i', '', $texto));

        return match (true) {
            preg_match('/^\d{1,3}(,\d{3})+\.\d+$/', $numero) === 1 => str_replace(',', '', $numero),
            preg_match('/^\d+,\d{1,2}$/', $numero) === 1 => str_replace(',', '.', $numero),
            default => $numero,
        };
    }

    /** "21/12/2026" → "2026-12-21". */
    public static function fecha(string $texto): string
    {
        return preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $texto, $partes) === 1
            ? sprintf('%s-%02d-%02d', $partes[3], $partes[2], $partes[1])
            : $texto;
    }

    /** Para comparar nombres sin distinguir mayúsculas, tildes ni espacios. */
    public static function clave(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
