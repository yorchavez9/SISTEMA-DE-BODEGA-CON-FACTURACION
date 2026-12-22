<?php

namespace App\Modules\Reportes\Queries;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Periodo;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Support\Dinero;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * El panel de inicio: cómo va el negocio en el período elegido.
 * Cada dato aparece solo si el usuario podría verlo en su propia pantalla.
 */
class PanelDeInicio
{
    public const array PERIODOS = ['hoy', 'ayer', 'semana', 'mes', 'anio', 'personalizado'];

    private const int FILAS = 5;

    private const int RECIENTES = 6;

    /** Hasta dos meses se ve día por día; más, por mes. */
    private const int DIAS_POR_DIA = 62;

    public function __construct(
        private readonly ReporteVentas $ventas,
        private readonly ReporteCaja $caja,
    ) {}

    /**
     * @param  array<string, mixed>  $consulta  Los filtros tal como llegan en la URL.
     * @return array<string, mixed>
     */
    public function datos(User $usuario, Sucursal $activa, array $consulta): array
    {
        $puede = fn (Permiso $permiso): bool => $usuario->can($permiso->value);
        $reportes = $puede(Permiso::ReportesVer);
        $cobra = $puede(Permiso::VentasCobrar);
        $todasLasVentas = $reportes || $puede(Permiso::VentasVerTodas);
        // Quien solo cobra ve lo que vendió él; sin ninguno de los dos, nada.
        $vendedor = $todasLasVentas ? null : ($cobra ? $usuario->id : false);

        [$filtros, $sucursales, $opciones] = $this->filtros($usuario, $activa, $consulta);
        [$periodo, $anterior] = $this->periodos($filtros);
        $escala = $this->escala($periodo);
        $documento = $filtros['tipo'] ?: null;

        return [
            'generado' => now()->toIso8601String(),
            'filtros' => $filtros,
            'periodo' => ['desde' => $periodo->desde->toDateString(), 'hasta' => $periodo->hasta->toDateString(), 'escala' => $escala],
            'sucursales' => $opciones,
            'ventas' => $vendedor === false ? null
                : $this->resumen($sucursales, $periodo, $anterior, $vendedor ?: null, $documento, $reportes && $puede(Permiso::CostosVer)),
            'serie' => $vendedor === false ? null
                : $this->serie($sucursales, $periodo, $escala, $vendedor ?: null, $documento, $reportes || $puede(Permiso::ComprasGestionar)),
            'documentos' => $reportes ? $this->documentos($sucursales, $periodo) : null,
            'sunat' => $reportes || $puede(Permiso::ComprobantesGestionar) ? $this->sunat($sucursales, $periodo, $documento) : null,
            'pagos' => $reportes ? $this->pagos($sucursales, $periodo, $documento) : null,
            'rendimiento' => $reportes && count($sucursales) > 1 ? $this->rendimiento($sucursales, $periodo, $documento) : null,
            'productos' => $reportes ? $this->ranking($sucursales, $periodo, $documento, 'producto') : null,
            'categorias' => $reportes ? $this->ranking($sucursales, $periodo, $documento, 'categoria') : null,
            'clientes' => $reportes ? $this->clientes($sucursales, $periodo, $documento) : null,
            'compras' => $reportes || $puede(Permiso::ComprasGestionar) ? $this->compras($sucursales, $periodo) : null,
            'caja' => $reportes ? $this->cajaDelPeriodo($sucursales, $periodo) : null,
            'por_cobrar' => $cobra ? $this->porCobrar() : null,
            'por_pagar' => $puede(Permiso::ComprasGestionar) ? $this->porPagar($sucursales) : null,
            'recientes' => $vendedor === false ? null : $this->recientes($sucursales, $vendedor ?: null, $documento),
            'cajas' => $cobra || $puede(Permiso::CajaSupervisar)
                ? $this->cajas($sucursales, $puede(Permiso::CajaSupervisar) ? null : $usuario->id)
                : null,
            'stock' => $puede(Permiso::InventarioVer) ? $this->stock($sucursales) : null,
            'vencimientos' => $puede(Permiso::InventarioVer) ? $this->vencimientos($sucursales) : null,
            'fiados' => $cobra ? $this->fiadosVencidos() : null,
            'comprobantes' => $puede(Permiso::ComprobantesGestionar)
                ? DB::table('comprobantes')->whereIn('sucursal_id', $sucursales)->whereIn('estado', array_column(EstadoComprobante::conProblema(), 'value'))->count()
                : null,
        ];
    }

    /**
     * Lo que no se entiende se cambia por lo inicial: un enlace guardado nunca falla.
     *
     * @param  array<string, mixed>  $consulta
     * @return array{0: array{periodo: string, desde: string, hasta: string, sucursal: string, tipo: string}, 1: list<int>, 2: list<array{valor: string, etiqueta: string}>}
     */
    private function filtros(User $usuario, Sucursal $activa, array $consulta): array
    {
        $disponibles = $usuario->sucursalesDisponibles();
        $pedida = $consulta['sucursal'] ?? null;
        $todas = $pedida === 'todas' && $disponibles->count() > 1;
        $sucursal = $disponibles->first(fn (Sucursal $una): bool => (string) $una->id === $pedida) ?? $activa;
        $periodo = in_array($consulta['periodo'] ?? null, self::PERIODOS, true) ? (string) $consulta['periodo'] : 'mes';
        $tipo = in_array($consulta['tipo'] ?? null, array_column(DocumentoVenta::cases(), 'value'), true) ? (string) $consulta['tipo'] : '';
        $personalizado = Periodo::deTexto($consulta['desde'] ?? null, $consulta['hasta'] ?? null);

        return [
            [
                'periodo' => $periodo,
                'desde' => $personalizado->desde->toDateString(),
                'hasta' => $personalizado->hasta->toDateString(),
                'sucursal' => $todas ? 'todas' : (string) $sucursal->id,
                'tipo' => $tipo,
            ],
            array_values($todas ? $disponibles->map(fn (Sucursal $una): int => $una->id)->all() : [$sucursal->id]),
            $disponibles->count() > 1
                ? array_values($disponibles->map(fn (Sucursal $una): array => ['valor' => (string) $una->id, 'etiqueta' => $una->nombre])->all())
                : [],
        ];
    }

    /**
     * El período y con cuál compararlo: el mismo tramo del día, la semana,
     * el mes o el año anterior; uno personalizado, con los días previos.
     *
     * @param  array{periodo: string, desde: string, hasta: string}  $filtros
     * @return array{Periodo, Periodo}
     */
    private function periodos(array $filtros): array
    {
        $hoy = CarbonImmutable::today();
        [$desde, $hasta] = match ($filtros['periodo']) {
            'hoy' => [$hoy, $hoy],
            'ayer' => [$hoy->subDay(), $hoy->subDay()],
            'semana' => [$hoy->startOfWeek(CarbonInterface::MONDAY), $hoy],
            'anio' => [$hoy->startOfYear(), $hoy],
            'personalizado' => [CarbonImmutable::parse($filtros['desde']), CarbonImmutable::parse($filtros['hasta'])],
            default => [$hoy->startOfMonth(), $hoy],
        };
        $periodo = Periodo::entre($desde, $hasta);
        $mover = match ($filtros['periodo']) {
            'hoy', 'ayer' => fn (CarbonImmutable $dia): CarbonImmutable => $dia->subDay(),
            'semana' => fn (CarbonImmutable $dia): CarbonImmutable => $dia->subWeek(),
            'mes' => fn (CarbonImmutable $dia): CarbonImmutable => $dia->subMonthNoOverflow(),
            'anio' => fn (CarbonImmutable $dia): CarbonImmutable => $dia->subYearNoOverflow(),
            default => fn (CarbonImmutable $dia): CarbonImmutable => $dia->subDays(count($periodo->dias())),
        };

        return [$periodo, Periodo::entre($mover($periodo->desde), $mover($periodo->hasta))];
    }

    private function escala(Periodo $periodo): string
    {
        $dias = count($periodo->dias());

        return match (true) {
            $dias === 1 => 'hora',
            $dias <= self::DIAS_POR_DIA => 'dia',
            default => 'mes',
        };
    }

    /**
     * @param  list<int>  $sucursales
     * @return array<string, mixed>
     */
    private function resumen(array $sucursales, Periodo $periodo, Periodo $anterior, ?int $vendedor, ?string $documento, bool $verCostos): array
    {
        $actual = $this->ventas->totales($sucursales, $periodo, $vendedor, $documento);
        $previo = $this->ventas->totales($sucursales, $anterior, $vendedor, $documento);
        $hoy = CarbonImmutable::today();
        $hasta = fn (CarbonImmutable $desde): string => Cifras::dinero($this->ventas->totales($sucursales, Periodo::entre($desde, $hoy), $vendedor, $documento)->total);
        $utilidad = Cifras::restar($actual->base, $actual->costo);
        $utilidadPrevia = Cifras::restar($previo->base, $previo->costo);

        return [
            'propias' => $vendedor !== null,
            'total' => Cifras::dinero($actual->total),
            'cantidad' => (int) $actual->ventas,
            'ticket' => (int) $actual->ventas > 0 ? Cifras::dividir($actual->total, (string) $actual->ventas, 1, 2) : null,
            'anterior' => Cifras::dinero($previo->total),
            'variacion' => $this->variacion($actual->total, $previo->total),
            'cantidad_anterior' => (int) $previo->ventas,
            'utilidad' => $verCostos ? [
                'monto' => $utilidad,
                'margen' => Dinero::de(Cifras::dinero($actual->base))->esMayorQue(Dinero::cero()) ? Cifras::dividir($utilidad, $actual->base, 100, 1) : null,
                'variacion' => $this->variacion($utilidad, $utilidadPrevia),
            ] : null,
            'pulso' => [
                'hoy' => $hasta($hoy),
                'semana' => $hasta($hoy->startOfWeek(CarbonInterface::MONDAY)),
                'mes' => $hasta($hoy->startOfMonth()),
                'anio' => $hasta($hoy->startOfYear()),
            ],
        ];
    }

    /** Cuánto cambió, en porcentaje; sin base para comparar, nada. */
    private function variacion(mixed $actual, mixed $anterior): ?string
    {
        $base = Dinero::de(Cifras::dinero($anterior));

        if (! $base->esMayorQue(Dinero::cero())) {
            return null;
        }

        return Cifras::dividir(Cifras::restar($actual, $anterior), Cifras::dinero($anterior), 100, 1);
    }

    /**
     * Ventas (y compras, si las ve) en cada hora, día o mes del período.
     *
     * @param  list<int>  $sucursales
     * @return array{escala: string, compras: bool, puntos: list<array{clave: string, ventas: string, compras: string|null}>}
     */
    private function serie(array $sucursales, Periodo $periodo, string $escala, ?int $vendedor, ?string $documento, bool $verCompras): array
    {
        $ventas = $this->ventas->agrupar(new Filtros($sucursales, $periodo, $escala, false, $documento), null, $vendedor)->pluck('total', 'grupo');
        // Las compras se anotan por día: no hay hora con qué compararlas.
        $conCompras = $verCompras && $escala !== 'hora';
        $compras = $conCompras ? $this->comprasAgrupadas($sucursales, $periodo, $escala) : collect();

        $claves = match ($escala) {
            'hora' => array_map(fn (int $hora): string => (string) $hora, range(0, 23)),
            'mes' => $periodo->meses(),
            default => $periodo->dias(),
        };

        return [
            'escala' => $escala,
            'compras' => $conCompras,
            'puntos' => array_map(fn (string $clave): array => [
                'clave' => $clave,
                'ventas' => Cifras::dinero($ventas[$clave] ?? 0),
                'compras' => $conCompras ? Cifras::dinero($compras[$clave] ?? 0) : null,
            ], $claves),
        ];
    }

    /**
     * @param  list<int>  $sucursales
     * @return Collection<array-key, mixed>
     */
    private function comprasAgrupadas(array $sucursales, Periodo $periodo, string $escala): Collection
    {
        return $this->comprasDe($sucursales, $periodo)
            ->selectRaw(($escala === 'mes' ? "DATE_FORMAT(c.fecha, '%Y-%m')" : 'c.fecha').' AS grupo, SUM(c.total) AS total')
            ->groupBy('grupo')
            ->pluck('total', 'grupo');
    }

    /**
     * Cuánto se vendió con cada documento.
     *
     * @param  list<int>  $sucursales
     * @return list<array{tipo: string, nombre: string, total: string, cantidad: int}>
     */
    private function documentos(array $sucursales, Periodo $periodo): array
    {
        $grupos = $this->ventas->agrupar(new Filtros($sucursales, $periodo, 'documento', false))->keyBy('grupo');

        return array_map(fn (DocumentoVenta $tipo): array => [
            'tipo' => $tipo->value,
            'nombre' => $tipo === DocumentoVenta::Nota ? 'Nota de venta' : $tipo->etiqueta(),
            'total' => Cifras::dinero($grupos[$tipo->value]->total ?? 0),
            'cantidad' => (int) ($grupos[$tipo->value]->ventas ?? 0),
        ], DocumentoVenta::cases());
    }

    /**
     * Comprobantes electrónicos del período según SUNAT, en el entorno en que
     * trabaja hoy la empresa de cada sucursal.
     * Las notas de venta no se envían: con ese filtro no hay nada que contar.
     *
     * @param  list<int>  $sucursales
     * @return array<string, mixed>
     */
    private function sunat(array $sucursales, Periodo $periodo, ?string $documento): array
    {
        $grupos = ConexionFacturacion::vigentes(DB::table('comprobantes'))
            ->whereIn('sucursal_id', $sucursales)
            ->whereBetween('fecha_emision', [$periodo->desde->toDateString(), $periodo->hasta->toDateString()])
            ->when($documento === DocumentoVenta::Nota->value, fn (Builder $consulta) => $consulta->whereRaw('1 = 0'))
            ->when(in_array($documento, [DocumentoVenta::Boleta->value, DocumentoVenta::Factura->value], true), fn (Builder $consulta) => $consulta->where('tipo', $documento))
            ->selectRaw('tipo, estado, COUNT(*) AS cantidad')
            ->groupBy('tipo', 'estado')
            ->get();
        $contar = fn (EstadoComprobante ...$estados): int => (int) $grupos->whereIn('estado', array_column($estados, 'value'))->sum('cantidad');

        return [
            'total' => (int) $grupos->sum('cantidad'),
            'aceptados' => $contar(EstadoComprobante::Aceptado),
            'en_proceso' => $contar(...EstadoComprobante::enProceso()),
            'con_problemas' => $contar(...EstadoComprobante::conProblema()),
            'anulados' => $contar(EstadoComprobante::Anulado),
            'por_tipo' => array_map(fn (TipoComprobante $tipo): array => [
                'nombre' => $tipo->etiqueta(),
                'cantidad' => (int) $grupos->where('tipo', $tipo->value)->sum('cantidad'),
            ], array_values(array_filter(TipoComprobante::cases(), fn (TipoComprobante $tipo): bool => $tipo->esDePago()))),
            'beta' => ConexionFacturacion::enPruebas($sucursales),
            'no_aplica' => $documento === DocumentoVenta::Nota->value,
        ];
    }

    /**
     * Con qué pagaron las ventas del período (sin contar el vuelto).
     *
     * @param  list<int>  $sucursales
     * @return list<array{nombre: string, total: string}>
     */
    private function pagos(array $sucursales, Periodo $periodo, ?string $documento): array
    {
        return array_values(DB::table('venta_pagos AS p')
            ->join('ventas AS v', 'v.id', 'p.venta_id')
            ->join('metodos_pago AS m', 'm.id', 'p.metodo_pago_id')
            ->whereIn('v.sucursal_id', $sucursales)
            ->where('v.created_at', '>=', $periodo->desde)
            ->where('v.created_at', '<', $periodo->fin())
            ->when($documento !== null, fn (Builder $consulta) => $consulta->where('v.tipo_documento', $documento))
            ->selectRaw('m.nombre, SUM(p.monto) AS total')
            ->groupBy('m.id', 'm.nombre')
            ->orderByDesc('total')
            ->get()
            ->map(fn (stdClass $fila): array => ['nombre' => (string) $fila->nombre, 'total' => Cifras::dinero($fila->total)])
            ->all());
    }

    /**
     * @param  list<int>  $sucursales
     * @return list<array{nombre: string, total: string, ventas: int}>
     */
    private function rendimiento(array $sucursales, Periodo $periodo, ?string $documento): array
    {
        return array_values($this->ventas->agrupar(new Filtros($sucursales, $periodo, 'sucursal', false, $documento))
            ->map(fn (stdClass $fila): array => ['nombre' => (string) $fila->grupo, 'total' => Cifras::dinero($fila->total), 'ventas' => (int) $fila->ventas])
            ->all());
    }

    /**
     * Lo más vendido: productos o categorías.
     *
     * @param  list<int>  $sucursales
     * @return list<array{nombre: string, total: string}>
     */
    private function ranking(array $sucursales, Periodo $periodo, ?string $documento, string $agrupar): array
    {
        return array_values($this->ventas->agrupar(new Filtros($sucursales, $periodo, $agrupar, false, $documento), self::FILAS)
            ->filter(fn (stdClass $fila): bool => (float) $fila->total > 0)
            ->map(fn (stdClass $fila): array => ['nombre' => (string) $fila->grupo, 'total' => Cifras::dinero($fila->total)])
            ->all());
    }

    /**
     * Quienes más compraron en el período: primero los que más vuelven.
     *
     * @param  list<int>  $sucursales
     * @return list<array{id: int, nombre: string, ventas: int, total: string}>
     */
    private function clientes(array $sucursales, Periodo $periodo, ?string $documento): array
    {
        return array_values(DB::table('ventas AS v')
            ->join('clientes AS c', 'c.id', 'v.cliente_id')
            ->whereIn('v.sucursal_id', $sucursales)
            ->where('v.es_deuda_anterior', false)
            ->where('v.created_at', '>=', $periodo->desde)
            ->where('v.created_at', '<', $periodo->fin())
            ->when($documento !== null, fn (Builder $consulta) => $consulta->where('v.tipo_documento', $documento))
            ->selectRaw('c.id, c.nombre, COUNT(*) AS ventas, SUM(v.total - v.devuelto) AS total')
            ->groupBy('c.id', 'c.nombre')
            ->orderByDesc('ventas')
            ->orderByDesc('total')
            ->limit(self::FILAS)
            ->get()
            ->map(fn (stdClass $fila): array => ['id' => (int) $fila->id, 'nombre' => (string) $fila->nombre, 'ventas' => (int) $fila->ventas, 'total' => Cifras::dinero($fila->total)])
            ->all());
    }

    /**
     * @param  list<int>  $sucursales
     * @return array{total: string, cantidad: int}
     */
    private function compras(array $sucursales, Periodo $periodo): array
    {
        $sumas = $this->comprasDe($sucursales, $periodo)->selectRaw('COUNT(*) AS cantidad, COALESCE(SUM(c.total), 0) AS total')->first();

        return ['total' => Cifras::dinero($sumas->total ?? 0), 'cantidad' => (int) ($sumas->cantidad ?? 0)];
    }

    /** @param  list<int>  $sucursales */
    private function comprasDe(array $sucursales, Periodo $periodo): Builder
    {
        return DB::table('compras AS c')
            ->whereIn('c.sucursal_id', $sucursales)
            ->whereNull('c.anulada_at')
            ->whereBetween('c.fecha', [$periodo->desde->toDateString(), $periodo->hasta->toDateString()]);
    }

    /**
     * @param  list<int>  $sucursales
     * @return array{ingresos: string, egresos: string}
     */
    private function cajaDelPeriodo(array $sucursales, Periodo $periodo): array
    {
        $caja = $this->caja->totales($sucursales, $periodo);

        return ['ingresos' => Cifras::dinero($caja->ingresos), 'egresos' => Cifras::dinero($caja->egresos)];
    }

    /**
     * Fiados de toda la empresa: se cobran en cualquier sucursal.
     *
     * @return array{total: string, vencido: string, clientes: int}
     */
    private function porCobrar(): array
    {
        $sumas = DB::table('ventas')->where('saldo', '>', 0)
            ->selectRaw('COALESCE(SUM(saldo), 0) AS total, COALESCE(SUM(IF(vence_el < ?, saldo, 0)), 0) AS vencido, COUNT(DISTINCT cliente_id) AS clientes', [today()->toDateString()])
            ->first();

        return ['total' => Cifras::dinero($sumas->total ?? 0), 'vencido' => Cifras::dinero($sumas->vencido ?? 0), 'clientes' => (int) ($sumas->clientes ?? 0)];
    }

    /**
     * Compras a crédito que falta pagar.
     *
     * @param  list<int>  $sucursales
     * @return array{total: string, vencido: string, compras: int}
     */
    private function porPagar(array $sucursales): array
    {
        $sumas = DB::table('compras')->whereIn('sucursal_id', $sucursales)->whereNull('anulada_at')->where('saldo', '>', 0)
            ->selectRaw('COALESCE(SUM(saldo), 0) AS total, COALESCE(SUM(IF(vence_el < ?, saldo, 0)), 0) AS vencido, COUNT(*) AS compras', [today()->toDateString()])
            ->first();

        return ['total' => Cifras::dinero($sumas->total ?? 0), 'vencido' => Cifras::dinero($sumas->vencido ?? 0), 'compras' => (int) ($sumas->compras ?? 0)];
    }

    /**
     * Las últimas ventas, para ver el movimiento sin ir a Ventas.
     *
     * @param  list<int>  $sucursales
     * @return list<array<string, mixed>>
     */
    private function recientes(array $sucursales, ?int $vendedor, ?string $documento): array
    {
        return array_values(DB::table('ventas AS v')
            ->leftJoin('clientes AS c', 'c.id', 'v.cliente_id')
            ->whereIn('v.sucursal_id', $sucursales)
            ->where('v.es_deuda_anterior', false)
            ->when($vendedor !== null, fn (Builder $consulta) => $consulta->where('v.user_id', $vendedor))
            ->when($documento !== null, fn (Builder $consulta) => $consulta->where('v.tipo_documento', $documento))
            ->orderByDesc('v.id')
            ->limit(self::RECIENTES)
            ->get(['v.id', 'v.tipo_documento', 'v.total', 'v.saldo', 'v.devuelto', 'v.created_at', 'c.nombre AS cliente'])
            ->map(fn (stdClass $fila): array => [
                'id' => (int) $fila->id,
                'documento' => DocumentoVenta::from($fila->tipo_documento) === DocumentoVenta::Nota ? 'Nota de venta' : DocumentoVenta::from($fila->tipo_documento)->etiqueta(),
                'cliente' => $fila->cliente,
                'total' => Cifras::dinero($fila->total),
                'credito' => (float) $fila->saldo > 0,
                'devuelta' => (float) $fila->devuelto > 0,
                'fecha' => CarbonImmutable::parse($fila->created_at)->toIso8601String(),
            ])
            ->all());
    }

    /**
     * @param  list<int>  $sucursales
     * @return list<array{id: int, nombre: string, usuario: string, desde: string}>
     */
    private function cajas(array $sucursales, ?int $usuario): array
    {
        return array_values(SesionCaja::query()->with(['caja', 'usuario'])
            ->whereNull('cerrada_at')
            ->whereHas('caja', fn ($consulta) => $consulta->whereIn('sucursal_id', $sucursales))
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

    /**
     * @param  list<int>  $sucursales
     * @return array{cantidad: int, productos: list<array{id: int, nombre: string, cantidad: string, minimo: string}>}
     */
    private function stock(array $sucursales): array
    {
        // Sin mínimo definido no se sabe si falta: esos se ven en Inventario.
        $consulta = DB::table('existencias AS e')
            ->join('productos AS p', 'p.id', 'e.producto_id')
            ->whereIn('e.sucursal_id', $sucursales)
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
     * Lotes vencidos o por vencer. Sin ninguno, no hay aviso: muchas bodegas
     * no controlan vencimientos.
     *
     * @param  list<int>  $sucursales
     * @return array{cantidad: int, lotes: list<array{id: int, producto: string, vence_el: string, dias: int, cantidad: string}>}|null
     */
    private function vencimientos(array $sucursales): ?array
    {
        $consulta = DB::table('lotes AS l')
            ->join('productos AS p', 'p.id', 'l.producto_id')
            ->whereIn('l.sucursal_id', $sucursales)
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
}
