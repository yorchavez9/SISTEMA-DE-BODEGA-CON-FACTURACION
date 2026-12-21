<?php

namespace App\Modules\Reportes\Services;

use App\Modules\Reportes\Enums\Formato;

/** Tabla lista para la pantalla y para Excel: ambas muestran lo mismo. */
final readonly class Reporte
{
    /**
     * @param  list<array{clave: string, titulo: string, formato: Formato}>  $columnas
     * @param  list<array<string, string|int|null>>  $filas
     * @param  array<string, string|int|null>  $totales  Vacío si no tiene sentido sumar.
     * @param  list<array{titulo: string, valor: string|int|null, formato: Formato}>  $resumen
     * @param  array{titulo: string, etiqueta: string, valor: string, formato: Formato}|null  $grafico  Claves de columna.
     */
    public function __construct(
        public array $columnas,
        public array $filas,
        public array $totales = [],
        public array $resumen = [],
        public ?array $grafico = null,
        public ?string $nota = null,
    ) {}

    /** @return array{clave: string, titulo: string, formato: Formato} */
    public static function columna(string $clave, string $titulo, Formato $formato = Formato::Dinero): array
    {
        return ['clave' => $clave, 'titulo' => $titulo, 'formato' => $formato];
    }

    /** @return array{titulo: string, valor: string|int|null, formato: Formato} */
    public static function dato(string $titulo, string|int|null $valor, Formato $formato = Formato::Dinero): array
    {
        return ['titulo' => $titulo, 'valor' => $valor, 'formato' => $formato];
    }
}
