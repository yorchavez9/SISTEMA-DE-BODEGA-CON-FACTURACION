<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Sale del kardex, así que sirve para cualquier fecha pasada. */
class ReporteInventario implements ConsultaReporte
{
    public function ejecutar(Filtros $filtros): Reporte
    {
        return $filtros->agrupar === 'movimiento' ? $this->porMovimiento($filtros) : $this->porProducto($filtros);
    }

    private function porProducto(Filtros $filtros): Reporte
    {
        // Se parte del último saldo de cada producto; recorrer toda la historia sería lento.
        $ultimo = $this->movimientos($filtros)->max('m.id');
        $ultimos = DB::table('movimientos_stock AS m')->whereIn('m.sucursal_id', $filtros->sucursales)->where('m.id', '<=', $ultimo)
            ->selectRaw('MAX(m.id) AS id')->groupBy('m.producto_id', 'm.sucursal_id');
        $saldos = DB::table('movimientos_stock AS s')->joinSub($ultimos, 'u', 'u.id', 's.id')
            ->selectRaw('s.producto_id, SUM(s.saldo_cantidad) AS final, SUM(s.saldo_cantidad * s.saldo_costo) AS valor')
            ->groupBy('s.producto_id');
        $cambios = $this->movimientos($filtros)
            ->where('m.created_at', '>=', $filtros->periodo->desde)
            ->selectRaw('m.producto_id, SUM(IF(m.cantidad > 0, m.cantidad, 0)) AS entradas, -SUM(IF(m.cantidad < 0, m.cantidad, 0)) AS salidas')
            ->groupBy('m.producto_id');

        $grupos = DB::table('productos AS p')
            ->joinSub($saldos, 'v', 'v.producto_id', 'p.id')
            ->leftJoinSub($cambios, 'c', 'c.producto_id', 'p.id')
            ->selectRaw('p.nombre AS grupo, v.final, v.valor, COALESCE(c.entradas, 0) AS entradas, COALESCE(c.salidas, 0) AS salidas')
            ->selectRaw('v.final - COALESCE(c.entradas, 0) + COALESCE(c.salidas, 0) AS inicial')
            ->orderBy('p.nombre')
            ->orderBy('p.id')
            ->get();
        $valor = Cifras::dinero(Cifras::sumar($grupos, 'valor'));

        return new Reporte(
            columnas: [
                Reporte::columna('grupo', 'Producto', Formato::Texto),
                Reporte::columna('inicial', 'Al inicio', Formato::Cantidad),
                Reporte::columna('entradas', 'Entradas', Formato::Cantidad),
                Reporte::columna('salidas', 'Salidas', Formato::Cantidad),
                Reporte::columna('final', 'Al final', Formato::Cantidad),
                ...($filtros->verCostos ? [Reporte::columna('valor', 'Valor')] : []),
            ],
            filas: array_values($grupos->map(fn (stdClass $grupo): array => [
                'grupo' => (string) $grupo->grupo,
                'inicial' => Cifras::cantidad($grupo->inicial),
                'entradas' => Cifras::cantidad($grupo->entradas),
                'salidas' => Cifras::cantidad($grupo->salidas),
                'final' => Cifras::cantidad($grupo->final),
                ...($filtros->verCostos ? ['valor' => Cifras::dinero($grupo->valor)] : []),
            ])->all()),
            totales: $filtros->verCostos ? ['valor' => $valor] : [],
            resumen: [
                Reporte::dato('Productos con stock', $grupos->filter(fn (stdClass $grupo): bool => Cifras::cantidad($grupo->final) !== '0.000')->count(), Formato::Entero),
                ...($filtros->verCostos ? [Reporte::dato('Valor al final', $valor)] : []),
            ],
            nota: 'Productos con movimientos hasta el final del período. El valor es el stock por su costo promedio.',
        );
    }

    private function porMovimiento(Filtros $filtros): Reporte
    {
        $grupos = $this->movimientos($filtros)
            ->where('m.created_at', '>=', $filtros->periodo->desde)
            ->selectRaw('m.tipo, COUNT(*) AS movimientos, COUNT(DISTINCT m.producto_id) AS productos')
            ->selectRaw('SUM(IF(m.cantidad > 0, m.cantidad * m.costo_unitario, 0)) AS entra, -SUM(IF(m.cantidad < 0, m.cantidad * m.costo_unitario, 0)) AS sale')
            ->groupBy('m.tipo')
            ->orderByDesc('movimientos')
            ->get();

        return new Reporte(
            columnas: [
                Reporte::columna('grupo', 'Movimiento', Formato::Texto),
                Reporte::columna('movimientos', 'Movimientos', Formato::Entero),
                Reporte::columna('productos', 'Productos', Formato::Entero),
                ...($filtros->verCostos ? [Reporte::columna('entra', 'Valor que entró'), Reporte::columna('sale', 'Valor que salió')] : []),
            ],
            filas: array_values($grupos->map(fn (stdClass $grupo): array => [
                'grupo' => TipoMovimiento::from($grupo->tipo)->etiqueta(),
                'movimientos' => (int) $grupo->movimientos,
                'productos' => (int) $grupo->productos,
                ...($filtros->verCostos ? ['entra' => Cifras::dinero($grupo->entra), 'sale' => Cifras::dinero($grupo->sale)] : []),
            ])->all()),
            totales: [
                'movimientos' => (int) $grupos->sum('movimientos'),
                ...($filtros->verCostos ? ['entra' => Cifras::dinero(Cifras::sumar($grupos, 'entra')), 'sale' => Cifras::dinero(Cifras::sumar($grupos, 'sale'))] : []),
            ],
        );
    }

    /** Todo lo ocurrido hasta el final del período. */
    private function movimientos(Filtros $filtros): Builder
    {
        return DB::table('movimientos_stock AS m')
            ->whereIn('m.sucursal_id', $filtros->sucursales)
            ->where('m.created_at', '<', $filtros->periodo->fin());
    }
}
