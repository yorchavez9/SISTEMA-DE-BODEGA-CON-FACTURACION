<?php

namespace App\Modules\Importacion\Services;

final readonly class Fila
{
    /**
     * @param  int  $numero  El de Excel, para que la persona la encuentre.
     * @param  array<string, string>  $valores
     */
    public function __construct(public int $numero, private array $valores) {}

    public function texto(string $columna): string
    {
        return $this->valores[$columna] ?? '';
    }

    public function numero(string $columna): string
    {
        return Celda::numero($this->texto($columna));
    }
}
