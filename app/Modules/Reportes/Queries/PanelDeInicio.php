<?php

namespace App\Modules\Reportes\Queries;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Periodo;
use App\Modules\Seguridad\Enums\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Cada dato aparece solo si el usuario podría verlo en su propia pantalla. */
class PanelDeInicio
{
    private const int DIAS_DEL_GRAFICO = 14;

    private const int FILAS = 5;

    public function __construct(private readonly ReporteVentas $ventas, private readonly ReporteCaja $caja) {}

    /** @return array<string, mixed> */
    public function datos(User $usuario, Sucursal $sucursal): array
    {
        $puede = fn (Permiso $permiso): bool => $usuario->can($permiso->value);
        $reportes = $puede(Permiso::ReportesVer);
        $cobra = $puede(Permiso::VentasCobrar);

        return [
            'ventas' => match (true) {
                $reportes || $puede(Permiso::VentasVerTodas) => $this->vendido($sucursal, null),
                $cobra => $this->vendido($sucursal, $usuario->id),
                default => null,
            },
            'negocio' => $reportes ? $this->negocio($sucursal) : null,
            'cajas' => $cobra || $puede(Permiso::CajaSupervisar)
                ? $this->cajas($sucursal, $puede(Permiso::CajaSupervisar) ? null : $usuario->id)
                : null,
            'stock' => $puede(Permiso::InventarioVer) ? $this->stock($sucursal) : null,
            'vencimientos' => $puede(Permiso::InventarioVer) ? $this->vencimientos($sucursal) : null,
            'fiados' => $cobra ? $this->fiadosVencidos() : null,
            'comprobantes' => $puede(Permiso::ComprobantesGestionar)
                ? Comprobante::query()->where('sucursal_id', $sucursal->id)->whereIn('estado', EstadoComprobante::conProblema())->count()
                : null,
        ];
    }

    /** @return array{propias: bool, hoy: string, cantidad: int, mes: string} */
    private function vendido(Sucursal $sucursal, ?int $usuario): array
    {
        $hoy = $this->ventas->totales([$sucursal->id], Periodo::hoy(), $usuario);

        return [
            'propias' => $usuario !== null,
            'hoy' => Cifras::dinero($hoy->total),
            'cantidad' => (int) $hoy->ventas,
            'mes' => Cifras::dinero($this->ventas->totales([$sucursal->id], $this->mes(), $usuario)->total),
        ];
    }

    /** @return array<string, mixed> */
    private function negocio(Sucursal $sucursal): array
    {
        $hoy = CarbonImmutable::today();
        $caja = $this->caja->totales([$sucursal->id], Periodo::hoy());
        $dias = Periodo::entre($hoy->subDays(self::DIAS_DEL_GRAFICO - 1), $hoy);
        $porDia = $this->ventas->agrupar(new Filtros([$sucursal->id], $dias, 'dia', false))->pluck('total', 'grupo');

        return [
            'ingresos' => Cifras::dinero($caja->ingresos),
            'egresos' => Cifras::dinero($caja->egresos),
            'dias' => array_map(fn (string $dia): array => ['etiqueta' => $dia, 'valor' => Cifras::dinero($porDia[$dia] ?? 0)], $dias->dias()),
            'mas_vendidos' => array_values($this->ventas->agrupar(new Filtros([$sucursal->id], $this->mes(), 'producto', false), self::FILAS)
                ->map(fn (stdClass $producto): array => ['nombre' => (string) $producto->grupo, 'total' => Cifras::dinero($producto->total)])
                ->filter(fn (array $producto): bool => (float) $producto['total'] > 0)
                ->all()),
        ];
    }

    /** @return list<array{id: int, nombre: string, usuario: string, desde: string}> */
    private function cajas(Sucursal $sucursal, ?int $usuario): array
    {
        return array_values(SesionCaja::query()->with(['caja', 'usuario'])
            ->whereNull('cerrada_at')
            ->whereRelation('caja', 'sucursal_id', $sucursal->id)
            ->when($usuario !== null, fn ($consulta) => $consulta->where('user_id', $usuario))
            ->orderBy('id')
            ->get()
            ->map(fn (SesionCaja $sesion): array => [
                'id' => $sesion->id,
                'nombre' => $sesion->caja->nombre,
                'usuario' => $sesion->usuario->name,
                'desde' => $sesion->abierta_at->toIso8601String(),
            ])
            ->all());
    }

    /** @return array{cantidad: int, productos: list<array{id: int, nombre: string, cantidad: string, minimo: string}>} */
    private function stock(Sucursal $sucursal): array
    {
        // Sin mínimo definido no se sabe si falta: esos se ven en Inventario.
        $consulta = DB::table('existencias AS e')
            ->join('productos AS p', 'p.id', 'e.producto_id')
            ->where('e.sucursal_id', $sucursal->id)
            ->where('p.activo', true)
            ->where('p.es_servicio', false)
            ->where('e.stock_minimo', '>', 0)
            ->whereColumn('e.cantidad', '<=', 'e.stock_minimo');

        return [
            'cantidad' => (clone $consulta)->count(),
            'productos' => array_values($consulta->orderByRaw('e.cantidad / e.stock_minimo')->orderBy('p.nombre')->limit(self::FILAS)
                ->get(['p.id', 'p.nombre', 'e.cantidad', 'e.stock_minimo'])
                ->map(fn (stdClass $fila): array => ['id' => (int) $fila->id, 'nombre' => $fila->nombre, 'cantidad' => $fila->cantidad, 'minimo' => $fila->stock_minimo])
                ->all()),
        ];
    }

    /**
     * Lotes vencidos o por vencer. Sin ninguno, no hay tarjeta: muchas bodegas
     * no controlan vencimientos.
     *
     * @return array{cantidad: int, lotes: list<array{id: int, producto: string, vence_el: string, dias: int, cantidad: string}>}|null
     */
    private function vencimientos(Sucursal $sucursal): ?array
    {
        $consulta = DB::table('lotes AS l')
            ->join('productos AS p', 'p.id', 'l.producto_id')
            ->where('l.sucursal_id', $sucursal->id)
            ->where('l.cantidad', '>', 0)
            ->where('p.controla_vencimiento', true)
            ->where('l.vence_el', '<=', today()->addDays(Configuracion::avisos()['dias_por_vencer'])->toDateString());
        $cantidad = (clone $consulta)->count();

        return $cantidad === 0 ? null : [
            'cantidad' => $cantidad,
            'lotes' => array_values($consulta->orderBy('l.vence_el')->orderBy('l.id')->limit(self::FILAS)
                ->get(['l.id', 'p.nombre', 'l.vence_el', 'l.cantidad'])
                ->map(fn (stdClass $fila): array => [
                    'id' => (int) $fila->id,
                    'producto' => $fila->nombre,
                    'vence_el' => (string) $fila->vence_el,
                    'dias' => (int) today()->diffInDays(CarbonImmutable::parse($fila->vence_el), false),
                    'cantidad' => $fila->cantidad,
                ])->all()),
        ];
    }

    /**
     * Deudas vencidas en toda la empresa: se cobran en cualquier sucursal.
     *
     * @return array{clientes: int, monto: string}|null
     */
    private function fiadosVencidos(): ?array
    {
        $vencidas = DB::table('ventas')->where('saldo', '>', 0)->where('vence_el', '<', today()->toDateString());
        $clientes = (clone $vencidas)->distinct()->count('cliente_id');

        return $clientes === 0 ? null : ['clientes' => $clientes, 'monto' => Cifras::dinero((string) $vencidas->sum('saldo'))];
    }

    private function mes(): Periodo
    {
        return Periodo::entre(CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today());
    }
}
