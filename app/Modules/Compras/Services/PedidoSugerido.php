<?php

namespace App\Modules\Compras\Services;

use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Qué conviene comprar en una sucursal: lo que se vende cada día por los días
 * a cubrir, nunca por debajo del mínimo ni por encima del máximo, menos lo que
 * ya hay. El proveedor y la presentación salen de la última compra.
 */
final class PedidoSugerido
{
    public const array PERIODOS = [15, 30, 60, 90];

    public const array COBERTURAS = [7, 15, 30];

    /** Con menos días de stock que esto, el producto es urgente. */
    public const int DIAS_URGENTE = 3;

    /**
     * @return list<array{
     *     producto_id: int, producto: string, codigo: string, unidad: string,
     *     stock: string, minimo: string, por_dia: string, alcanza: int|null,
     *     urgencia: 'agotado'|'urgente'|'bajo_minimo'|'reponer',
     *     pedir: string, presentacion: string|null, paquetes: string|null,
     *     proveedor_id: int|null, proveedor: string|null, telefono: string|null,
     *     costo: string|null, importe: string|null
     * }>
     */
    public function calcular(Sucursal $sucursal, int $periodo, int $cobertura): array
    {
        $vendidos = DB::table('movimientos_stock')
            ->where('sucursal_id', $sucursal->id)
            ->whereIn('tipo', [TipoMovimiento::Venta->value, TipoMovimiento::Devolucion->value])
            ->where('created_at', '>=', now()->subDays($periodo))
            ->groupBy('producto_id')
            ->selectRaw('producto_id, -SUM(cantidad) as neto')
            ->pluck('neto', 'producto_id');

        $existencias = DB::table('existencias as e')
            ->join('productos as p', 'p.id', '=', 'e.producto_id')
            ->join('unidades_medida as u', 'u.id', '=', 'p.unidad_id')
            ->where('e.sucursal_id', $sucursal->id)
            ->where('p.activo', true)
            ->where('p.es_servicio', false)
            ->get(['p.id', 'p.nombre', 'p.codigo_interno', 'u.nombre as unidad', 'u.permite_decimales', 'e.cantidad', 'e.stock_minimo', 'e.stock_maximo']);

        $compras = $this->ultimasCompras($existencias->map(fn (object $fila): int => (int) $fila->id)->all());
        $sugeridos = [];

        foreach ($existencias as $fila) {
            $stock = BigDecimal::of((string) $fila->cantidad);
            $minimo = BigDecimal::of((string) $fila->stock_minimo);
            $vendido = BigDecimal::of((string) ($vendidos[$fila->id] ?? '0'));
            $porDia = $vendido->isPositive() ? $vendido->dividedBy($periodo, 3, RoundingMode::HalfUp) : BigDecimal::zero();

            $objetivo = BigDecimal::max($porDia->multipliedBy($cobertura), $minimo);

            if ($fila->stock_maximo !== null && BigDecimal::of((string) $fila->stock_maximo)->isPositive()) {
                $objetivo = BigDecimal::min($objetivo, BigDecimal::max(BigDecimal::of((string) $fila->stock_maximo), $minimo));
            }

            $faltan = $objetivo->minus($stock);

            if (! $faltan->isPositive()) {
                continue;
            }

            $compra = $compras[$fila->id] ?? null;
            $factor = $compra !== null ? BigDecimal::of((string) $compra->factor) : BigDecimal::one();
            $paquetes = null;

            // Se pide en la presentación de la última compra, por unidades completas.
            if ($factor->isGreaterThan(1)) {
                $paquetes = $faltan->dividedBy($factor, 0, RoundingMode::Up);
                $pedir = $paquetes->multipliedBy($factor);
            } else {
                $pedir = $fila->permite_decimales ? $faltan->toScale(3, RoundingMode::Up) : $faltan->toScale(0, RoundingMode::Up);
            }

            $costo = $compra !== null ? BigDecimal::of((string) $compra->costo_unitario) : null;
            $alcanza = $porDia->isPositive() ? $stock->dividedBy($porDia, 0, RoundingMode::Down)->toInt() : null;

            $sugeridos[] = [
                'producto_id' => (int) $fila->id,
                'producto' => (string) $fila->nombre,
                'codigo' => (string) $fila->codigo_interno,
                'unidad' => (string) $fila->unidad,
                'stock' => (string) $stock->toScale(3),
                'minimo' => (string) $minimo->toScale(3),
                'por_dia' => (string) $porDia,
                'alcanza' => $alcanza,
                'urgencia' => match (true) {
                    ! $stock->isPositive() => 'agotado',
                    $alcanza !== null && $alcanza < self::DIAS_URGENTE => 'urgente',
                    $stock->isLessThan($minimo) => 'bajo_minimo',
                    default => 'reponer',
                },
                'pedir' => (string) $pedir->toScale(3),
                'presentacion' => $paquetes !== null ? (string) $compra?->presentacion : null,
                'paquetes' => $paquetes !== null ? (string) $paquetes : null,
                'proveedor_id' => $compra !== null ? (int) $compra->proveedor_id : null,
                'proveedor' => $compra?->proveedor,
                'telefono' => $compra?->telefono,
                'costo' => $costo !== null ? (string) $costo->toScale(2, RoundingMode::HalfUp) : null,
                'importe' => $costo !== null ? (string) $costo->multipliedBy($pedir)->toScale(2, RoundingMode::HalfUp) : null,
            ];
        }

        // Lo agotado y lo que se acaba primero, arriba.
        $orden = ['agotado' => 0, 'urgente' => 1, 'bajo_minimo' => 2, 'reponer' => 3];
        usort($sugeridos, fn (array $a, array $b): int => [$orden[$a['urgencia']], $a['alcanza'] ?? PHP_INT_MAX, $a['producto']]
            <=> [$orden[$b['urgencia']], $b['alcanza'] ?? PHP_INT_MAX, $b['producto']]);

        return $sugeridos;
    }

    /**
     * La última compra no anulada de cada producto, en cualquier sucursal.
     *
     * @param  array<int, int>  $productos  Ids de producto.
     * @return array<int, object{factor: string, presentacion: string, costo_unitario: string, proveedor_id: int, proveedor: string, telefono: string|null}>
     */
    private function ultimasCompras(array $productos): array
    {
        if ($productos === []) {
            return [];
        }

        $ordenadas = DB::table('compra_detalles as d')
            ->join('compras as c', 'c.id', '=', 'd.compra_id')
            ->join('proveedores as pr', 'pr.id', '=', 'c.proveedor_id')
            ->whereNull('c.anulada_at')
            ->whereIn('d.producto_id', $productos)
            ->selectRaw('d.producto_id, d.factor, d.presentacion, d.costo_unitario, c.proveedor_id, pr.nombre as proveedor, pr.telefono,
                ROW_NUMBER() OVER (PARTITION BY d.producto_id ORDER BY c.fecha DESC, d.id DESC) as orden');

        /** @var array<int, object{factor: string, presentacion: string, costo_unitario: string, proveedor_id: int, proveedor: string, telefono: string|null}> */
        return DB::query()->fromSub($ordenadas, 'u')->where('orden', 1)->get()->keyBy('producto_id')->all();
    }
}
