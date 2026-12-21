<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Reporte;

interface ConsultaReporte
{
    public function ejecutar(Filtros $filtros): Reporte;
}
