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
        /** Solo un tipo de documento de venta (DocumentoVenta), o todos. */
        public ?string $documento = null,
    ) {}
}
