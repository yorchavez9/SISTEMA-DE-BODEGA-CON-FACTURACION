<?php

namespace App\Modules\Reportes\Services;

use App\Modules\Reportes\Enums\Formato;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class LibroExcel
{
    /** @param  list<string>  $encabezado  Líneas sobre la tabla: de qué es el reporte. */
    public function escribir(Reporte $reporte, array $encabezado, string $ruta): void
    {
        $negrita = new Style(fontBold: true);
        $libro = new Writer(new Options(DEFAULT_COLUMN_WIDTH: 18));
        $libro->openToFile($ruta);

        foreach ($encabezado as $indice => $linea) {
            $libro->addRow(new Row([new StringCell($linea, $indice === 0 ? $negrita : null)]));
        }

        $libro->addRow(new Row([]));
        $libro->addRow(new Row(array_map(fn (array $columna): Cell => new StringCell($columna['titulo'], $negrita), $reporte->columnas)));

        foreach ($reporte->filas as $fila) {
            $libro->addRow($this->fila($reporte, $fila, new Style));
        }

        if ($reporte->totales !== [] && $reporte->filas !== []) {
            $libro->addRow($this->fila($reporte, [$reporte->columnas[0]['clave'] => 'Total', ...$reporte->totales], $negrita, total: true));
        }

        $libro->close();
    }

    /** @param  array<string, string|int|null>  $fila */
    private function fila(Reporte $reporte, array $fila, Style $estilo, bool $total = false): Row
    {
        $celdas = [];

        foreach ($reporte->columnas as $indice => $columna) {
            $formato = $total && $indice === 0 ? Formato::Texto : $columna['formato'];
            $celdas[] = $this->celda($fila[$columna['clave']] ?? null, $formato, $estilo);
        }

        return new Row($celdas);
    }

    private function celda(string|int|null $valor, Formato $formato, Style $estilo): Cell
    {
        // El texto nunca se escribe como fórmula, aunque el nombre empiece con "=".
        return match (true) {
            $valor === null => new EmptyCell(null, $estilo),
            $formato === Formato::Dia => new DateTimeCell(CarbonImmutable::parse((string) $valor), $estilo->withFormat('dd/mm/yyyy')),
            $formato === Formato::FechaHora => new DateTimeCell(CarbonImmutable::parse((string) $valor)->setTimezone(config()->string('app.timezone')), $estilo->withFormat('dd/mm/yyyy hh:mm')),
            $formato === Formato::Entero => new NumericCell((int) $valor, $estilo),
            $formato->numerico() => new NumericCell((float) $valor, $estilo->withFormat(match ($formato) {
                Formato::Cantidad => '#,##0.###',
                Formato::Porcentaje => '0.0"%"',
                default => '#,##0.00',
            })),
            default => new StringCell((string) $valor, $estilo),
        };
    }
}
