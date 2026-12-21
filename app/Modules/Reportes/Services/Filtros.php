<?php

namespace App\Modules\Reportes\Services;

final readonly class Filtros
{
    /** @param  list<int>  $sucursales */
    public function __construct(
        public array $sucursales,
        public Periodo $periodo,
        public string $agrupar,
        public bool $verCostos,
    ) {}
}
