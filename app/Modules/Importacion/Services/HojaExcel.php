<?php

namespace App\Modules\Importacion\Services;

use App\Modules\Importacion\Exceptions\ArchivoInvalido;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as OpcionesDeLectura;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;
use ZipArchive;

class HojaExcel
{
    /** Unos 20 segundos de carga: con más, el servidor web podría cortar la espera. */
    public const int FILAS_MAXIMAS = 1000;

    /** Hasta dónde se busca la fila de títulos. */
    private const int FILAS_DE_TITULO = 10;

    /**
     * Lo que puede ocupar el archivo ya descomprimido. Mil filas caben con
     * holgura; más es un archivo armado para agotar la memoria del servidor.
     */
    private const int BYTES_DESCOMPRIMIDOS = 30 * 1024 * 1024;

    /** @return list<Fila> */
    public function leer(string $ruta, Importador $importador): array
    {
        $this->exigirTamanoRazonable($ruta);
        $lector = new Reader(new OpcionesDeLectura(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $lector->open($ruta);

            foreach ($lector->getSheetIterator() as $hoja) {
                // Solo la primera hoja: las demás son instrucciones o notas.
                return $this->filas($hoja->getRowIterator(), $importador);
            }
        } catch (ArchivoInvalido $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            throw new ArchivoInvalido('No se pudo leer el archivo. Ábrelo en Excel, guárdalo como .xlsx y vuelve a intentarlo.');
        } finally {
            $lector->close();
        }

        return [];
    }

    /** Un .xlsx es un zip: se revisa lo que ocupará antes de que el lector lo abra. */
    private function exigirTamanoRazonable(string $ruta): void
    {
        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
            throw new ArchivoInvalido('No se pudo leer el archivo. Ábrelo en Excel, guárdalo como .xlsx y vuelve a intentarlo.');
        }

        $total = 0;

        for ($indice = 0; $indice < $zip->numFiles; $indice++) {
            $total += (int) ($zip->statIndex($indice)['size'] ?? 0);
        }

        $zip->close();

        if ($total > self::BYTES_DESCOMPRIMIDOS) {
            throw new ArchivoInvalido('El archivo es demasiado grande por dentro. Copia solo los datos en la plantilla y vuelve a intentarlo.');
        }
    }

    public function escribirPlantilla(Importador $importador, string $ruta): void
    {
        $negrita = new Style(fontBold: true);
        $comoTexto = (new Style)->withFormat('@');
        $columnas = $importador->columnas();
        $libro = new Writer(new Options(DEFAULT_COLUMN_WIDTH: 20));
        $libro->openToFile($ruta);
        $libro->getCurrentSheet()->setName('Datos');
        $libro->addRow(new Row(array_map(
            fn (array $columna): Cell => new StringCell($columna['titulo'].(($columna['obligatoria'] ?? false) ? ' *' : ''), $negrita),
            array_values($columnas),
        )));

        // Como texto, Excel no quita los ceros iniciales de los códigos.
        $vacia = new Row(array_map(
            fn (array $columna): Cell => new EmptyCell(null, ($columna['codigo'] ?? false) ? $comoTexto : null),
            array_values($columnas),
        ));

        for ($fila = 0; $fila < self::FILAS_MAXIMAS; $fila++) {
            $libro->addRow($vacia);
        }

        $libro->addNewSheetAndMakeItCurrent()->setName('Instrucciones');
        $libro->addRow(new Row(array_map(fn (string $titulo): Cell => new StringCell($titulo, $negrita), ['Columna', 'Obligatoria', 'Qué escribir', 'Ejemplo'])));

        foreach ($columnas as $columna) {
            $libro->addRow(new Row(array_map(
                fn (string $texto): Cell => new StringCell($texto),
                [$columna['titulo'], ($columna['obligatoria'] ?? false) ? 'Sí' : 'No', $columna['ayuda'], $columna['ejemplo']],
            )));
        }

        $libro->close();
    }

    /**
     * @param  iterable<Row>  $origen
     * @return list<Fila>
     */
    private function filas(iterable $origen, Importador $importador): array
    {
        $posiciones = null;
        $filas = [];
        $numero = 0;

        foreach ($origen as $fila) {
            $numero++;
            $valores = array_map($this->valor(...), $fila->cells);

            if ($posiciones === null) {
                $posiciones = $this->titulos($valores, $importador);

                if ($posiciones === null && $numero >= self::FILAS_DE_TITULO) {
                    break;
                }

                continue;
            }

            $datos = array_map(fn (int $posicion): string => $valores[$posicion] ?? '', $posiciones);

            if (implode('', $datos) !== '') {
                $filas[] = new Fila($numero, $datos);
            }

            // El límite de lectura evita recorrer un millón de filas con formato y sin datos.
            if (count($filas) > self::FILAS_MAXIMAS || $numero > self::FILAS_MAXIMAS * 5) {
                throw new ArchivoInvalido('El archivo tiene demasiadas filas. Divídelo en archivos de '.self::FILAS_MAXIMAS.' como máximo.');
            }
        }

        if ($posiciones === null) {
            throw new ArchivoInvalido('No se encontraron los títulos de las columnas. Usa la plantilla.');
        }

        if ($filas === []) {
            throw new ArchivoInvalido('El archivo no tiene datos en la primera hoja.');
        }

        return $filas;
    }

    /**
     * @param  array<int, string>  $valores
     * @return array<string, int>|null Posición de cada columna; nulo si esta fila no son los títulos.
     */
    private function titulos(array $valores, Importador $importador): ?array
    {
        $claves = array_map(fn (string $valor): string => Celda::clave(rtrim($valor, '* ')), $valores);
        $posiciones = [];
        $faltan = [];

        foreach ($importador->columnas() as $columna => $datos) {
            $posicion = array_search(Celda::clave($datos['titulo']), $claves, true);

            if ($posicion !== false) {
                $posiciones[$columna] = $posicion;
            } elseif ($datos['obligatoria'] ?? false) {
                $faltan[] = $datos['titulo'];
            }
        }

        // Una coincidencia suelta puede ser el título del documento.
        if (count($posiciones) < 2 && $faltan !== []) {
            return null;
        }

        if ($faltan !== []) {
            throw new ArchivoInvalido('Faltan columnas en el archivo: '.implode(', ', $faltan).'.');
        }

        return $posiciones === [] ? null : $posiciones;
    }

    private function valor(Cell $celda): string
    {
        if ($celda instanceof ErrorCell) {
            // "#N/A" no pasa las validaciones; tomarlo como vacío ocultaría el problema.
            return $celda->getRawValue();
        }

        return Celda::texto($celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue());
    }
}
