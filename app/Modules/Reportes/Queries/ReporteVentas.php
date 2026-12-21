<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Periodo;
use App\Modules\Reportes\Services\Reporte;
use App\Support\Dinero;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lo vendido menos lo devuelto. Cada devolución cuenta el día en que se hizo, a
 * nombre de quien vendió, para que un período ya revisado no cambie después.
 */
class ReporteVentas implements ConsultaReporte
{
    private const string SUMAS = <<<'SQL'
        COUNT(DISTINCT IF(l.es_venta, l.venta_id, NULL)) AS ventas,
        COALESCE(SUM(l.unidades), 0) AS unidades,
        COALESCE(SUM(IF(l.es_venta, l.importe, 0)), 0) AS vendido,
        COALESCE(-SUM(IF(l.es_venta, 0, l.importe)), 0) AS devuelto,
        COALESCE(SUM(l.importe), 0) AS total,
        COALESCE(SUM(l.base), 0) AS base,
        COALESCE(SUM(l.costo), 0) AS costo
        SQL;

    public function ejecutar(Filtros $filtros): Reporte
    {
        $porFecha = in_array($filtros->agrupar, ['dia', 'mes'], true);
        $grupos = $this->agrupar($filtros);
        $total = $this->totales($filtros->sucursales, $filtros->periodo);

        $filas = array_values($grupos->map(fn (stdClass $grupo): array => [
            'grupo' => (string) $grupo->grupo,
            ...($filtros->agrupar === 'producto' ? ['unidades' => Cifras::cantidad($grupo->unidades)] : []),
            ...$this->cifras($grupo, $filtros->verCostos),
        ])->all());

        if ($porFecha) {
            $filas = $this->completar($filas, $filtros);
        }

        return new Reporte(
            columnas: [
                match ($filtros->agrupar) {
                    'dia' => Reporte::columna('grupo', 'Día', Formato::Dia),
                    'mes' => Reporte::columna('grupo', 'Mes', Formato::Mes),
                    'producto' => Reporte::columna('grupo', 'Producto', Formato::Texto),
                    'categoria' => Reporte::columna('grupo', 'Categoría', Formato::Texto),
                    default => Reporte::columna('grupo', 'Vendedor', Formato::Texto),
                },
                Reporte::columna('ventas', 'Ventas', Formato::Entero),
                ...($filtros->agrupar === 'producto' ? [Reporte::columna('unidades', 'Unidades', Formato::Cantidad)] : []),
                Reporte::columna('vendido', 'Vendido'),
                Reporte::columna('devuelto', 'Devuelto'),
                Reporte::columna('total', 'Total'),
                ...($filtros->verCostos ? [
                    Reporte::columna('base', 'Sin impuestos'),
                    Reporte::columna('costo', 'Costo'),
                    Reporte::columna('utilidad', 'Utilidad'),
                    Reporte::columna('margen', 'Margen', Formato::Porcentaje),
                ] : []),
            ],
            filas: $filas,
            totales: $this->cifras($total, $filtros->verCostos),
            resumen: [
                Reporte::dato('Total vendido', Cifras::dinero($total->total)),
                Reporte::dato('Ventas', (int) $total->ventas, Formato::Entero),
                Reporte::dato('Promedio por venta', Cifras::dividir($total->vendido, $total->ventas)),
                ...($filtros->verCostos ? [Reporte::dato('Utilidad', Cifras::restar($total->base, $total->costo))] : []),
            ],
            grafico: $porFecha ? ['titulo' => 'Total vendido', 'etiqueta' => 'grupo', 'valor' => 'total', 'formato' => Formato::Dinero] : null,
            nota: 'El total descuenta las devoluciones hechas en el período. Incluye notas de venta y ventas al fiado.'
                .($filtros->verCostos ? ' La utilidad es la venta sin impuestos menos el costo del producto; no descuenta gastos.' : '')
                .(in_array($filtros->agrupar, ['producto', 'categoria'], true) ? ' Una venta con varios productos cuenta una vez en cada fila.' : ''),
        );
    }

    /** @param  list<int>  $sucursales */
    public function totales(array $sucursales, Periodo $periodo, ?int $usuario = null): stdClass
    {
        return $this->lineas($sucursales, $periodo)
            ->when($usuario !== null, fn (Builder $consulta) => $consulta->where('l.user_id', $usuario))
            ->selectRaw(self::SUMAS)
            ->get()
            ->firstOrFail();
    }

    /** @return Collection<int, stdClass> */
    public function agrupar(Filtros $filtros, ?int $limite = null): Collection
    {
        $consulta = $this->lineas($filtros->sucursales, $filtros->periodo);

        match ($filtros->agrupar) {
            'dia' => $consulta->selectRaw('DATE(l.fecha) AS grupo')->groupBy('grupo')->orderBy('grupo'),
            'mes' => $consulta->selectRaw("DATE_FORMAT(l.fecha, '%Y-%m') AS grupo")->groupBy('grupo')->orderBy('grupo'),
            'producto' => $consulta->join('productos AS p', 'p.id', 'l.producto_id')
                ->selectRaw('p.id, p.nombre AS grupo')->groupBy('p.id', 'p.nombre')->orderByDesc('total')->orderBy('p.nombre'),
            'categoria' => $consulta->join('productos AS p', 'p.id', 'l.producto_id')->leftJoin('categorias AS c', 'c.id', 'p.categoria_id')
                ->selectRaw("c.id, COALESCE(c.nombre, 'Sin categoría') AS grupo")->groupBy('c.id', 'c.nombre')->orderByDesc('total'),
            default => $consulta->join('users AS u', 'u.id', 'l.user_id')
                ->selectRaw('u.id, u.name AS grupo')->groupBy('u.id', 'u.name')->orderByDesc('total'),
        };

        return $consulta->selectRaw(self::SUMAS)->when($limite !== null, fn (Builder $top) => $top->limit((int) $limite))->get();
    }

    /** @param  list<int>  $sucursales */
    private function lineas(array $sucursales, Periodo $periodo): Builder
    {
        $ventas = DB::table('ventas AS v')
            ->join('venta_detalles AS d', 'd.venta_id', 'v.id')
            ->whereIn('v.sucursal_id', $sucursales)
            ->where('v.created_at', '>=', $periodo->desde)
            ->where('v.created_at', '<', $periodo->fin())
            ->selectRaw('1 AS es_venta, v.id AS venta_id, v.user_id, v.created_at AS fecha, d.producto_id,
                d.cantidad * d.factor AS unidades, d.total AS importe, d.base AS base,
                d.cantidad * d.factor * COALESCE(d.costo_unitario, 0) AS costo');

        // Lo que no volvió al stock sigue siendo un costo.
        $devoluciones = DB::table('devoluciones AS r')
            ->join('ventas AS v', 'v.id', 'r.venta_id')
            ->join('devolucion_detalles AS rd', 'rd.devolucion_id', 'r.id')
            ->join('venta_detalles AS d', 'd.id', 'rd.venta_detalle_id')
            ->whereIn('v.sucursal_id', $sucursales)
            ->where('r.created_at', '>=', $periodo->desde)
            ->where('r.created_at', '<', $periodo->fin())
            ->selectRaw('0, v.id, v.user_id, r.created_at, d.producto_id,
                -rd.cantidad * d.factor, -rd.importe, COALESCE(-rd.importe * d.base / NULLIF(d.total, 0), 0),
                IF(rd.reingresa_stock, -rd.cantidad * d.factor * COALESCE(d.costo_unitario, 0), 0)');

        return DB::query()->fromSub($ventas->unionAll($devoluciones), 'l');
    }

    /** @return array<string, string|int|null> */
    private function cifras(stdClass $sumas, bool $verCostos): array
    {
        $base = Cifras::dinero($sumas->base);
        $utilidad = Cifras::restar($sumas->base, $sumas->costo);

        return [
            'ventas' => (int) $sumas->ventas,
            'vendido' => Cifras::dinero($sumas->vendido),
            'devuelto' => Cifras::dinero($sumas->devuelto),
            'total' => Cifras::dinero($sumas->total),
            ...($verCostos ? [
                'base' => $base,
                'costo' => Cifras::dinero($sumas->costo),
                'utilidad' => $utilidad,
                // Con más devoluciones que ventas, el porcentaje no dice nada.
                'margen' => Dinero::de($base)->esMayorQue(Dinero::cero()) ? Cifras::dividir($utilidad, $base, 100, 1) : null,
            ] : []),
        ];
    }

    /**
     * Un día sin ventas también es un dato.
     *
     * @param  list<array<string, string|int|null>>  $filas
     * @return list<array<string, string|int|null>>
     */
    private function completar(array $filas, Filtros $filtros): array
    {
        $porGrupo = array_column($filas, null, 'grupo');
        $vacia = $this->cifras((object) ['ventas' => 0, 'vendido' => 0, 'devuelto' => 0, 'total' => 0, 'base' => 0, 'costo' => 0], $filtros->verCostos);
        $grupos = $filtros->agrupar === 'dia' ? $filtros->periodo->dias() : $filtros->periodo->meses();

        return array_map(fn (string $grupo): array => $porGrupo[$grupo] ?? ['grupo' => $grupo, ...$vacia], $grupos);
    }
}
