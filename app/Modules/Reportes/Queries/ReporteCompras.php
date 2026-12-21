<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Por la fecha del documento, sin las compras anuladas. */
class ReporteCompras implements ConsultaReporte
{
    private const string SUMAS = 'COUNT(*) AS compras, COALESCE(SUM(c.subtotal), 0) AS subtotal, COALESCE(SUM(c.impuestos), 0) AS impuestos, COALESCE(SUM(c.total), 0) AS total, COALESCE(SUM(c.saldo), 0) AS saldo';

    public function ejecutar(Filtros $filtros): Reporte
    {
        $total = $this->compras($filtros)->selectRaw(self::SUMAS)->get()->firstOrFail();
        $resumen = [
            Reporte::dato('Total comprado', Cifras::dinero($total->total)),
            Reporte::dato('Compras', (int) $total->compras, Formato::Entero),
            Reporte::dato('Por pagar', Cifras::dinero($total->saldo)),
        ];

        return $filtros->agrupar === 'producto' ? $this->porProducto($filtros, $resumen) : $this->porDocumento($filtros, $total, $resumen);
    }

    /** @param  list<array{titulo: string, valor: string|int|null, formato: Formato}>  $resumen */
    private function porDocumento(Filtros $filtros, stdClass $total, array $resumen): Reporte
    {
        $consulta = $this->compras($filtros);

        $columna = match ($filtros->agrupar) {
            'dia' => Reporte::columna('grupo', 'Día', Formato::Dia),
            'mes' => Reporte::columna('grupo', 'Mes', Formato::Mes),
            default => Reporte::columna('grupo', 'Proveedor', Formato::Texto),
        };

        match ($filtros->agrupar) {
            'dia' => $consulta->selectRaw('c.fecha AS grupo')->groupBy('c.fecha')->orderBy('c.fecha'),
            'mes' => $consulta->selectRaw("DATE_FORMAT(c.fecha, '%Y-%m') AS grupo")->groupBy('grupo')->orderBy('grupo'),
            default => $consulta->join('proveedores AS p', 'p.id', 'c.proveedor_id')
                ->selectRaw('p.id, p.nombre AS grupo')->groupBy('p.id', 'p.nombre')->orderByDesc('total'),
        };

        return new Reporte(
            columnas: [
                $columna,
                Reporte::columna('compras', 'Compras', Formato::Entero),
                Reporte::columna('subtotal', 'Subtotal'),
                Reporte::columna('impuestos', 'Impuestos'),
                Reporte::columna('total', 'Total'),
                Reporte::columna('saldo', 'Por pagar'),
            ],
            filas: array_values($consulta->selectRaw(self::SUMAS)->get()
                ->map(fn (stdClass $grupo): array => ['grupo' => (string) $grupo->grupo, ...$this->cifras($grupo)])->all()),
            totales: $this->cifras($total),
            resumen: $resumen,
            nota: 'Según la fecha del documento. No incluye compras anuladas.',
        );
    }

    /** @param  list<array{titulo: string, valor: string|int|null, formato: Formato}>  $resumen */
    private function porProducto(Filtros $filtros, array $resumen): Reporte
    {
        $grupos = $this->compras($filtros)
            ->join('compra_detalles AS d', 'd.compra_id', 'c.id')
            ->join('productos AS p', 'p.id', 'd.producto_id')
            ->selectRaw('p.id, p.nombre AS grupo, COUNT(DISTINCT c.id) AS compras, SUM(d.cantidad * d.factor) AS unidades, SUM(d.cantidad * d.factor * d.costo_unitario) AS costo')
            ->groupBy('p.id', 'p.nombre')
            ->orderByDesc('costo')
            ->get();

        return new Reporte(
            columnas: [
                Reporte::columna('grupo', 'Producto', Formato::Texto),
                Reporte::columna('compras', 'Compras', Formato::Entero),
                Reporte::columna('unidades', 'Unidades', Formato::Cantidad),
                Reporte::columna('promedio', 'Costo promedio'),
                Reporte::columna('costo', 'Costo'),
            ],
            filas: array_values($grupos->map(fn (stdClass $grupo): array => [
                'grupo' => (string) $grupo->grupo,
                'compras' => (int) $grupo->compras,
                'unidades' => Cifras::cantidad($grupo->unidades),
                'promedio' => Cifras::dividir($grupo->costo, $grupo->unidades),
                'costo' => Cifras::dinero($grupo->costo),
            ])->all()),
            totales: ['costo' => Cifras::dinero(Cifras::sumar($grupos, 'costo'))],
            resumen: $resumen,
            nota: 'El costo es el que entró al inventario: sin IGV si la compra da crédito fiscal. No incluye compras anuladas.',
        );
    }

    private function compras(Filtros $filtros): Builder
    {
        return DB::table('compras AS c')
            ->whereIn('c.sucursal_id', $filtros->sucursales)
            ->whereNull('c.anulada_at')
            ->whereBetween('c.fecha', [$filtros->periodo->desde->toDateString(), $filtros->periodo->hasta->toDateString()]);
    }

    /** @return array<string, string|int|null> */
    private function cifras(stdClass $sumas): array
    {
        return [
            'compras' => (int) $sumas->compras,
            'subtotal' => Cifras::dinero($sumas->subtotal),
            'impuestos' => Cifras::dinero($sumas->impuestos),
            'total' => Cifras::dinero($sumas->total),
            'saldo' => Cifras::dinero($sumas->saldo),
        ];
    }
}
