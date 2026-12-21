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
        COALESCE(SUM(l.ventas), 0) AS ventas,
        COALESCE(SUM(l.unidades), 0) AS unidades,
        COALESCE(SUM(l.vendido), 0) AS vendido,
        COALESCE(SUM(l.devuelto), 0) AS devuelto,
        COALESCE(SUM(l.vendido - l.devuelto), 0) AS total,
        COALESCE(SUM(l.base), 0) AS base,
        COALESCE(SUM(l.costo), 0) AS costo
        SQL;

    public function ejecutar(Filtros $filtros): Reporte
    {
        $porFecha = in_array($filtros->agrupar, ['dia', 'mes'], true);
        $grupos = $this->agrupar($filtros);
        $total = $this->sumar($grupos, $filtros);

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

    /**
     * El total sale de los grupos, sin volver a leer todas las líneas.
     *
     * @param  Collection<int, stdClass>  $grupos
     */
    private function sumar(Collection $grupos, Filtros $filtros): stdClass
    {
        $total = new stdClass;

        foreach (['vendido', 'devuelto', 'total', 'base', 'costo'] as $clave) {
            $total->{$clave} = Cifras::sumar($grupos, $clave);
        }

        // Una venta con varios productos está en varios grupos.
        $total->ventas = in_array($filtros->agrupar, ['producto', 'categoria'], true)
            ? DB::table('ventas')
                ->where('es_deuda_anterior', false)
                ->whereIn('sucursal_id', $filtros->sucursales)
                ->when($filtros->documento !== null, fn ($consulta) => $consulta->where('tipo_documento', $filtros->documento))
                ->where('created_at', '>=', $filtros->periodo->desde)
                ->where('created_at', '<', $filtros->periodo->fin())
                ->count()
            : (int) $grupos->sum('ventas');

        return $total;
    }

    /** @param  list<int>  $sucursales */
    public function totales(array $sucursales, Periodo $periodo, ?int $usuario = null, ?string $documento = null): stdClass
    {
        return $this->sumas($sucursales, $periodo, null, $usuario, $documento)->selectRaw(self::SUMAS)->get()->firstOrFail();
    }

    /** @return Collection<int, stdClass> */
    public function agrupar(Filtros $filtros, ?int $limite = null, ?int $usuario = null): Collection
    {
        $consulta = $this->sumas($filtros->sucursales, $filtros->periodo, $filtros->agrupar, $usuario, $filtros->documento);

        match ($filtros->agrupar) {
            'dia', 'mes', 'hora', 'documento' => $consulta->selectRaw('l.clave AS grupo')->groupBy('l.clave')->orderBy('l.clave'),
            'sucursal' => $consulta->join('sucursales AS s', 's.id', 'l.clave')
                ->selectRaw('s.nombre AS grupo')->groupBy('s.id', 's.nombre')->orderByDesc('total'),
            'producto' => $consulta->join('productos AS p', 'p.id', 'l.clave')
                ->selectRaw('p.nombre AS grupo')->groupBy('p.id', 'p.nombre')->orderByDesc('total')->orderBy('p.nombre'),
            'categoria' => $consulta->leftJoin('categorias AS c', 'c.id', 'l.clave')
                ->selectRaw("COALESCE(c.nombre, 'Sin categoría') AS grupo")->groupBy('c.id', 'c.nombre')->orderByDesc('total'),
            default => $consulta->join('users AS u', 'u.id', 'l.clave')
                ->selectRaw('u.name AS grupo')->groupBy('u.id', 'u.name')->orderByDesc('total'),
        };

        return $consulta->selectRaw(self::SUMAS)->when($limite !== null, fn (Builder $top) => $top->limit((int) $limite))->get();
    }

    /**
     * Ventas y devoluciones se suman por separado antes de unirlas: con un año
     * de datos, unir primero las líneas tarda el doble.
     *
     * @param  list<int>  $sucursales
     */
    private function sumas(array $sucursales, Periodo $periodo, ?string $agrupar, ?int $usuario = null, ?string $documento = null): Builder
    {
        $ventas = DB::table('ventas AS v')
            ->join('venta_detalles AS d', 'd.venta_id', 'v.id')
            ->selectRaw('COUNT(DISTINCT v.id) AS ventas, SUM(d.cantidad * d.factor) AS unidades, SUM(d.total) AS vendido, 0 AS devuelto,
                SUM(d.base) AS base, SUM(d.cantidad * d.factor * COALESCE(d.costo_unitario, 0)) AS costo');

        // Lo que no volvió al stock sigue siendo un costo.
        $devoluciones = DB::table('devoluciones AS r')
            ->join('ventas AS v', 'v.id', 'r.venta_id')
            ->join('devolucion_detalles AS rd', 'rd.devolucion_id', 'r.id')
            ->join('venta_detalles AS d', 'd.id', 'rd.venta_detalle_id')
            ->selectRaw('0, -SUM(rd.cantidad * d.factor), 0, SUM(rd.importe), COALESCE(-SUM(rd.importe * d.base / NULLIF(d.total, 0)), 0),
                -SUM(IF(rd.reingresa_stock, rd.cantidad * d.factor * COALESCE(d.costo_unitario, 0), 0))');

        foreach ([[$ventas, 'v.created_at'], [$devoluciones, 'r.created_at']] as [$parte, $fecha]) {
            $parte->whereIn('v.sucursal_id', $sucursales)
                ->where($fecha, '>=', $periodo->desde)
                ->where($fecha, '<', $periodo->fin())
                ->when($usuario !== null, fn (Builder $consulta) => $consulta->where('v.user_id', $usuario))
                ->when($documento !== null, fn (Builder $consulta) => $consulta->where('v.tipo_documento', $documento));

            if ($agrupar !== null) {
                $parte->when($agrupar === 'categoria', fn (Builder $consulta) => $consulta->join('productos AS p', 'p.id', 'd.producto_id'))
                    ->selectRaw(match ($agrupar) {
                        'dia' => "DATE({$fecha})",
                        'mes' => "DATE_FORMAT({$fecha}, '%Y-%m')",
                        'hora' => "HOUR({$fecha})",
                        'sucursal' => 'v.sucursal_id',
                        'documento' => 'v.tipo_documento',
                        'producto' => 'd.producto_id',
                        'categoria' => 'p.categoria_id',
                        default => 'v.user_id',
                    }.' AS clave')
                    ->groupBy('clave');
            }
        }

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
