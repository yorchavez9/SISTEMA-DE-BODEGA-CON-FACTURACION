<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Periodo;
use App\Modules\Reportes\Services\Reporte;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Dinero que entró y salió de las cajas, en todos los métodos de pago. */
class ReporteCaja implements ConsultaReporte
{
    private const string SUMAS = 'COUNT(*) AS movimientos, COALESCE(SUM(IF(m.monto > 0, m.monto, 0)), 0) AS ingresos, COALESCE(-SUM(IF(m.monto < 0, m.monto, 0)), 0) AS egresos';

    public function ejecutar(Filtros $filtros): Reporte
    {
        $total = $this->totales($filtros->sucursales, $filtros->periodo);
        $resumen = [
            Reporte::dato('Ingresos', Cifras::dinero($total->ingresos)),
            Reporte::dato('Egresos', Cifras::dinero($total->egresos)),
            Reporte::dato('Neto', Cifras::restar($total->ingresos, $total->egresos)),
        ];

        return $filtros->agrupar === 'turno' ? $this->porTurno($filtros, $resumen) : $this->porMovimiento($filtros, $total, $resumen);
    }

    /** @param  list<int>  $sucursales */
    public function totales(array $sucursales, Periodo $periodo): stdClass
    {
        return $this->movimientos($sucursales, $periodo)->selectRaw(self::SUMAS)->get()->firstOrFail();
    }

    /** @param  list<array{titulo: string, valor: string|int|null, formato: Formato}>  $resumen */
    private function porMovimiento(Filtros $filtros, stdClass $total, array $resumen): Reporte
    {
        $porMetodo = $filtros->agrupar === 'metodo';
        $consulta = $this->movimientos($filtros->sucursales, $filtros->periodo);
        $porMetodo
            ? $consulta->join('metodos_pago AS p', 'p.id', 'm.metodo_pago_id')->selectRaw('p.id, p.nombre AS grupo')->groupBy('p.id', 'p.nombre')
            : $consulta->selectRaw('m.tipo AS grupo')->groupBy('m.tipo');

        return new Reporte(
            columnas: [
                Reporte::columna('grupo', $porMetodo ? 'Método de pago' : 'Movimiento', Formato::Texto),
                Reporte::columna('movimientos', 'Movimientos', Formato::Entero),
                Reporte::columna('ingresos', 'Ingresos'),
                Reporte::columna('egresos', 'Egresos'),
                Reporte::columna('neto', 'Neto'),
            ],
            filas: array_values($consulta->selectRaw(self::SUMAS)->orderByDesc('ingresos')->orderByDesc('egresos')->get()
                ->map(fn (stdClass $grupo): array => [
                    'grupo' => $porMetodo ? (string) $grupo->grupo : TipoMovimientoCaja::from($grupo->grupo)->etiqueta(),
                    ...$this->cifras($grupo),
                ])->all()),
            totales: $this->cifras($total),
            resumen: $resumen,
            nota: 'No incluye el dinero con que se abrió cada caja.',
        );
    }

    /** @param  list<array{titulo: string, valor: string|int|null, formato: Formato}>  $resumen */
    private function porTurno(Filtros $filtros, array $resumen): Reporte
    {
        $turnos = DB::table('sesiones_caja AS s')
            ->join('cajas AS c', 'c.id', 's.caja_id')
            ->join('sucursales AS l', 'l.id', 'c.sucursal_id')
            ->join('users AS u', 'u.id', 's.user_id')
            ->whereIn('c.sucursal_id', $filtros->sucursales)
            ->where('s.abierta_at', '>=', $filtros->periodo->desde)
            ->where('s.abierta_at', '<', $filtros->periodo->fin())
            ->orderByDesc('s.id')
            ->get(['c.nombre AS caja', 'l.nombre AS sucursal', 'u.name AS cajero', 's.abierta_at', 's.cerrada_at', 's.monto_apertura', 's.efectivo_esperado', 's.efectivo_contado', 's.diferencia']);
        $diferencia = Cifras::dinero(Cifras::sumar($turnos, 'diferencia'));

        return new Reporte(
            columnas: [
                Reporte::columna('caja', 'Caja', Formato::Texto),
                Reporte::columna('cajero', 'Cajero', Formato::Texto),
                Reporte::columna('abierta', 'Apertura', Formato::FechaHora),
                Reporte::columna('cerrada', 'Cierre', Formato::FechaHora),
                Reporte::columna('inicial', 'Monto inicial'),
                Reporte::columna('esperado', 'Esperado'),
                Reporte::columna('contado', 'Contado'),
                Reporte::columna('diferencia', 'Diferencia'),
            ],
            filas: array_values($turnos->map(fn (stdClass $turno): array => [
                'caja' => count($filtros->sucursales) > 1 ? "{$turno->caja} · {$turno->sucursal}" : $turno->caja,
                'cajero' => $turno->cajero,
                'abierta' => CarbonImmutable::parse($turno->abierta_at)->toIso8601String(),
                'cerrada' => $turno->cerrada_at === null ? null : CarbonImmutable::parse($turno->cerrada_at)->toIso8601String(),
                'inicial' => $turno->monto_apertura,
                'esperado' => $turno->efectivo_esperado,
                'contado' => $turno->efectivo_contado,
                'diferencia' => $turno->diferencia,
            ])->all()),
            totales: ['diferencia' => $diferencia],
            resumen: [...$resumen, Reporte::dato('Diferencia al cerrar', $diferencia)],
            nota: 'Turnos abiertos en el período; esperado y contado son solo efectivo. Una diferencia negativa es dinero que faltó.',
        );
    }

    /** @param  list<int>  $sucursales */
    private function movimientos(array $sucursales, Periodo $periodo): Builder
    {
        return DB::table('movimientos_caja AS m')
            ->join('sesiones_caja AS s', 's.id', 'm.sesion_caja_id')
            ->join('cajas AS c', 'c.id', 's.caja_id')
            ->whereIn('c.sucursal_id', $sucursales)
            ->where('m.created_at', '>=', $periodo->desde)
            ->where('m.created_at', '<', $periodo->fin());
    }

    /** @return array<string, string|int|null> */
    private function cifras(stdClass $sumas): array
    {
        return [
            'movimientos' => (int) $sumas->movimientos,
            'ingresos' => Cifras::dinero($sumas->ingresos),
            'egresos' => Cifras::dinero($sumas->egresos),
            'neto' => Cifras::restar($sumas->ingresos, $sumas->egresos),
        ];
    }
}
