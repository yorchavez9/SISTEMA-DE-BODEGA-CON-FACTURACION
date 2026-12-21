<?php

namespace App\Modules\Importacion\Services;

/** Resultado de leer el archivo, antes de guardar nada. */
final class Revision
{
    /** @var list<array<string, mixed>> */
    public array $registros = [];

    /** @var list<array{fila: int, mensaje: string}> */
    public array $errores = [];

    /** @var list<array{fila: int, mensaje: string}> */
    public array $avisos = [];

    /** @var list<array{titulo: string, valor: string}> */
    public array $resumen = [];

    /** @param  list<string>  $mensajes */
    public function rechazar(Fila $fila, array $mensajes): void
    {
        foreach ($mensajes as $mensaje) {
            $this->errores[] = ['fila' => $fila->numero, 'mensaje' => $mensaje];
        }
    }

    public function avisar(Fila $fila, string $mensaje): void
    {
        $this->avisos[] = ['fila' => $fila->numero, 'mensaje' => $mensaje];
    }
}
