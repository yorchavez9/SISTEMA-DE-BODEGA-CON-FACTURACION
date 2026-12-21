<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Reporte;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Solo el entorno en uso: lo emitido en pruebas no se mezcla con lo real. */
class ReporteComprobantes implements ConsultaReporte
{
    public function ejecutar(Filtros $filtros): Reporte
    {
        $entorno = ConexionFacturacion::actual()?->entorno;
        $grupos = DB::table('comprobantes')
            ->whereIn('sucursal_id', $filtros->sucursales)
            ->whereBetween('fecha_emision', [$filtros->periodo->desde->toDateString(), $filtros->periodo->hasta->toDateString()])
            ->when($entorno, fn ($consulta) => $consulta->where('entorno', $entorno))
            ->selectRaw('tipo, estado, COUNT(*) AS cantidad, SUM(total) AS total')
            ->groupBy('tipo', 'estado')
            ->orderBy('tipo')
            ->orderByDesc('cantidad')
            ->get();
        $contar = fn (EstadoComprobante ...$estados): int => (int) $grupos->whereIn('estado', array_column($estados, 'value'))->sum('cantidad');

        return new Reporte(
            columnas: [
                Reporte::columna('grupo', 'Comprobante', Formato::Texto),
                Reporte::columna('estado', 'Estado', Formato::Texto),
                Reporte::columna('cantidad', 'Cantidad', Formato::Entero),
                Reporte::columna('total', 'Total'),
            ],
            filas: array_values($grupos->map(fn (stdClass $grupo): array => [
                'grupo' => TipoComprobante::from($grupo->tipo)->etiqueta(),
                'estado' => EstadoComprobante::from($grupo->estado)->etiqueta(),
                'cantidad' => (int) $grupo->cantidad,
                'total' => Cifras::dinero($grupo->total),
            ])->all()),
            // Sin suma de importes: las notas de crédito restan.
            totales: ['cantidad' => (int) $grupos->sum('cantidad')],
            resumen: [
                Reporte::dato('Aceptados', $contar(EstadoComprobante::Aceptado), Formato::Entero),
                Reporte::dato('En proceso', $contar(...EstadoComprobante::enProceso()), Formato::Entero),
                Reporte::dato('Con problemas', $contar(...EstadoComprobante::conProblema()), Formato::Entero),
                Reporte::dato('Anulados', $contar(EstadoComprobante::Anulado), Formato::Entero),
            ],
            nota: $entorno?->value === 'beta' ? 'Comprobantes de prueba: no tienen valor ante SUNAT.' : null,
        );
    }
}
