<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Código de barras Code 128 (ISO/IEC 15417), el que leen todos los lectores.
 * Usa el juego C para pares de dígitos (más corto) y el B para lo demás.
 */
final class Code128
{
    /** Anchos de barra y espacio de cada símbolo, en módulos. */
    private const array PATRONES = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const int INICIO_B = 104;

    private const int INICIO_C = 105;

    private const int CAMBIO_A_B = 100;

    private const int CAMBIO_A_C = 99;

    private const int FIN = 106;

    /** Módulos en blanco a cada lado: sin ellos el lector no encuentra el inicio. */
    private const int MARGEN = 10;

    /**
     * Valores de los símbolos, con inicio, control y fin.
     *
     * @return list<int>
     */
    public static function simbolos(string $texto): array
    {
        if ($texto === '' || preg_match('/^[\x20-\x7E]+$/D', $texto) !== 1) {
            throw new InvalidArgumentException('Code 128 admite letras, números y signos comunes, sin tildes.');
        }

        $valores = [];
        $juego = null;
        $posicion = 0;
        $largo = strlen($texto);

        while ($posicion < $largo) {
            $digitos = strspn($texto, '0123456789', $posicion);
            // Cuatro dígitos seguidos (o dos al final) ahorran espacio en el juego C.
            $usarC = $digitos >= 4 || ($digitos >= 2 && $digitos === $largo - $posicion && $juego === 'C');

            if ($usarC) {
                $pares = intdiv($digitos, 2) * 2;
                $valores[] = match ($juego) {
                    null => self::INICIO_C,
                    'B' => self::CAMBIO_A_C,
                    default => null,
                };
                $juego = 'C';

                for ($fin = $posicion + $pares; $posicion < $fin; $posicion += 2) {
                    $valores[] = (int) substr($texto, $posicion, 2);
                }

                continue;
            }

            $valores[] = match ($juego) {
                null => self::INICIO_B,
                'C' => self::CAMBIO_A_B,
                default => null,
            };
            $juego = 'B';
            $valores[] = ord($texto[$posicion]) - 32;
            $posicion++;
        }

        $valores = array_values(array_filter($valores, fn (?int $valor): bool => $valor !== null));
        $suma = $valores[0];

        foreach (array_slice($valores, 1) as $indice => $valor) {
            $suma += ($indice + 1) * $valor;
        }

        return [...$valores, $suma % 103, self::FIN];
    }

    /** Anchos alternados (barra, espacio, barra…) de todo el código, sin márgenes. */
    public static function anchos(string $texto): string
    {
        return implode('', array_map(fn (int $valor): string => self::PATRONES[$valor], self::simbolos($texto)));
    }

    /** Ancho total en módulos, con los márgenes en blanco. */
    public static function modulos(string $texto): int
    {
        return array_sum(array_map(intval(...), str_split(self::anchos($texto)))) + 2 * self::MARGEN;
    }

    /**
     * SVG a tamaño real. El ancho de cada barra es un múltiplo del módulo, en
     * milímetros, para que la impresora no lo deforme al redondear puntos.
     */
    public static function svg(string $texto, float $moduloMm, float $altoMm): string
    {
        $x = self::MARGEN;
        $barras = '';

        foreach (str_split(self::anchos($texto)) as $indice => $ancho) {
            if ($indice % 2 === 0) {
                $barras .= "<rect x=\"{$x}\" width=\"{$ancho}\" height=\"1\"/>";
            }

            $x += (int) $ancho;
        }

        $total = $x + self::MARGEN;
        $ancho = round($total * $moduloMm, 3);
        $nombre = htmlspecialchars($texto, ENT_QUOTES);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$total} 1\" preserveAspectRatio=\"none\" width=\"{$ancho}mm\" height=\"{$altoMm}mm\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"Código {$nombre}\">{$barras}</svg>";
    }
}
