<?php

namespace App\Modules\Reportes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Reportes\Enums\TipoReporte;
use App\Modules\Reportes\Queries\ReporteCaja;
use App\Modules\Reportes\Queries\ReporteCompras;
use App\Modules\Reportes\Queries\ReporteComprobantes;
use App\Modules\Reportes\Queries\ReporteInventario;
use App\Modules\Reportes\Queries\ReporteVentas;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\LibroExcel;
use App\Modules\Reportes\Services\Periodo;
use App\Modules\Reportes\Services\Reporte;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    /** Las demás filas se ven en Excel. */
    private const int FILAS_EN_PANTALLA = 200;

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request, TipoReporte $tipo = TipoReporte::Ventas): Response
    {
        [$filtros, $sucursal, $sucursales] = $this->filtros($request, $tipo);
        $reporte = $this->reporte($tipo, $filtros);

        return Inertia::render('reportes/index', [
            'tipo' => $tipo->value,
            'tipos' => array_values(array_map(
                fn (TipoReporte $opcion): array => ['valor' => $opcion->value, 'etiqueta' => $opcion->etiqueta()],
                array_filter(TipoReporte::cases(), fn (TipoReporte $opcion): bool => $filtros->verCostos || ! $opcion->exigeCostos()),
            )),
            'filtros' => [
                'desde' => $filtros->periodo->desde->toDateString(),
                'hasta' => $filtros->periodo->hasta->toDateString(),
                'agrupar' => $filtros->agrupar,
                'sucursal' => $sucursal === null ? 'todas' : (string) $sucursal->id,
            ],
            'recortado' => $filtros->periodo->recortado,
            'hoy' => today()->toDateString(),
            'agrupaciones' => array_map(
                fn (string $valor, string $etiqueta): array => ['valor' => $valor, 'etiqueta' => $etiqueta],
                array_keys($tipo->agrupaciones()),
                $tipo->agrupaciones(),
            ),
            'sucursales' => $sucursales,
            'reporte' => [
                'columnas' => $reporte->columnas,
                'filas' => array_slice($reporte->filas, 0, self::FILAS_EN_PANTALLA),
                'cantidad' => count($reporte->filas),
                'totales' => (object) $reporte->totales,
                'resumen' => $reporte->resumen,
                'grafico' => $reporte->grafico,
                'nota' => $reporte->nota,
            ],
        ]);
    }

    public function exportar(Request $request, TipoReporte $tipo, LibroExcel $libro): StreamedResponse
    {
        [$filtros, $sucursal] = $this->filtros($request, $tipo);
        $reporte = $this->reporte($tipo, $filtros);
        $periodo = $filtros->periodo;
        $agrupacion = $tipo->agrupaciones()[$filtros->agrupar];
        $encabezado = [
            "{$tipo->etiqueta()}, ".mb_strtolower($agrupacion),
            "Del {$periodo->desde->format('d/m/Y')} al {$periodo->hasta->format('d/m/Y')}",
            'Sucursal: '.($sucursal->nombre ?? 'todas'),
            ...array_filter([$reporte->nota]),
        ];

        return response()->streamDownload(function () use ($libro, $reporte, $encabezado): void {
            $temporal = (string) tempnam(sys_get_temp_dir(), 'reporte');

            try {
                $libro->escribir($reporte, $encabezado, $temporal);
                readfile($temporal);
            } finally {
                @unlink($temporal);
            }
        }, "{$tipo->value}-{$filtros->agrupar}_{$periodo->desde->toDateString()}_{$periodo->hasta->toDateString()}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Un filtro que no existe se cambia por el inicial: un enlace guardado nunca falla.
     *
     * @return array{Filtros, Sucursal|null, list<array{valor: string, etiqueta: string}>}
     */
    private function filtros(Request $request, TipoReporte $tipo): array
    {
        $usuario = $request->user();
        $verCostos = $usuario->can(Permiso::CostosVer->value);
        abort_if($tipo->exigeCostos() && ! $verCostos, 403);

        $activa = $this->activa->exigir($usuario);
        $disponibles = $usuario->sucursalesDisponibles();
        $pedida = $request->query('sucursal');
        $sucursal = $pedida === 'todas' ? null : ($disponibles->first(fn (Sucursal $una): bool => (string) $una->id === $pedida) ?? $activa);
        $agrupar = $request->query('agrupar');
        $agrupaciones = $tipo->agrupaciones();

        return [
            new Filtros(
                sucursales: array_values($sucursal === null ? $disponibles->map(fn (Sucursal $una): int => $una->id)->all() : [$sucursal->id]),
                periodo: Periodo::deTexto($request->query('desde'), $request->query('hasta')),
                agrupar: is_string($agrupar) && isset($agrupaciones[$agrupar]) ? $agrupar : array_key_first($agrupaciones),
                verCostos: $verCostos,
            ),
            $sucursal,
            array_values($disponibles->map(fn (Sucursal $una): array => ['valor' => (string) $una->id, 'etiqueta' => $una->nombre])->all()),
        ];
    }

    private function reporte(TipoReporte $tipo, Filtros $filtros): Reporte
    {
        return app(match ($tipo) {
            TipoReporte::Ventas => ReporteVentas::class,
            TipoReporte::Compras => ReporteCompras::class,
            TipoReporte::Inventario => ReporteInventario::class,
            TipoReporte::Caja => ReporteCaja::class,
            TipoReporte::Comprobantes => ReporteComprobantes::class,
        })->ejecutar($filtros);
    }
}
