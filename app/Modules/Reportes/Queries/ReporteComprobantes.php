<?php

namespace App\Modules\Reportes\Queries;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Reportes\Enums\Formato;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Reportes\Services\Filtros;
use App\Modules\Reportes\Services\Reporte;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Solo el entorno en uso: lo emitido en pruebas no se mezcla con lo real. */
class ReporteComprobantes implements ConsultaReporte
{
    /** Ni anulados ni rechazados cuentan en el registro: van con importes en cero. */
    private const array SIN_VALOR = [EstadoComprobante::Anulado, EstadoComprobante::Rechazado, EstadoComprobante::ErrorDatos];

    private const array COLUMNAS_IMPORTE = ['gravada', 'igv', 'exonerada', 'inafecta', 'ivap_base', 'ivap', 'icbper', 'total'];

    public function ejecutar(Filtros $filtros): Reporte
    {
        $entorno = ConexionFacturacion::actual()?->entorno;

        if ($filtros->agrupar === 'registro') {
            return $this->registro($filtros, $entorno);
        }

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

    /**
     * Una fila por comprobante, con los importes que se enviaron a la API.
     * Las notas de crédito restan.
     */
    private function registro(Filtros $filtros, ?Entorno $entorno): Reporte
    {
        $filas = [];
        $enProceso = 0;
        $consulta = DB::table('comprobantes AS c')
            ->leftJoin('comprobantes AS a', 'a.id', 'c.comprobante_afectado_id')
            ->whereIn('c.sucursal_id', $filtros->sucursales)
            ->whereBetween('c.fecha_emision', [$filtros->periodo->desde->toDateString(), $filtros->periodo->hasta->toDateString()])
            ->when($entorno, fn ($consulta) => $consulta->where('c.entorno', $entorno))
            ->select('c.id', 'c.fecha_emision', 'c.tipo', 'c.serie', 'c.correlativo', 'c.estado', 'c.payload', 'a.tipo AS a_tipo', 'a.serie AS a_serie', 'a.correlativo AS a_correlativo')
            ->orderBy('c.fecha_emision')->orderBy('c.tipo')->orderBy('c.serie')->orderBy('c.correlativo');

        foreach ($consulta->lazy(500) as $comprobante) {
            $estado = EstadoComprobante::from($comprobante->estado);
            $tipo = TipoComprobante::from($comprobante->tipo);
            $payload = json_decode((string) $comprobante->payload, true, flags: JSON_THROW_ON_ERROR);
            $cliente = is_array($payload['cliente'] ?? null) ? $payload['cliente'] : [];
            $enProceso += in_array($estado, EstadoComprobante::enProceso(), true) ? 1 : 0;

            $filas[] = [
                'fecha' => (string) $comprobante->fecha_emision,
                'tipo' => $tipo->value,
                'numero' => $comprobante->serie.'-'.$comprobante->correlativo,
                'doc_tipo' => (string) ($cliente['tipo_doc'] ?? ''),
                'doc_numero' => (string) ($cliente['num_doc'] ?? ''),
                'cliente' => (string) ($cliente['razon_social'] ?? ''),
                ...$this->importes(
                    in_array($estado, self::SIN_VALOR, true) ? [] : (is_array($payload['items'] ?? null) ? $payload['items'] : []),
                    $tipo === TipoComprobante::NotaCredito,
                ),
                'referencia' => $comprobante->a_serie === null ? null : "{$comprobante->a_tipo} {$comprobante->a_serie}-{$comprobante->a_correlativo}",
                'estado' => $estado->etiqueta(),
            ];
        }

        $totales = array_combine(self::COLUMNAS_IMPORTE, array_map(
            fn (string $clave): string => Cifras::dinero((string) array_reduce($filas, fn (BigDecimal $suma, array $fila): BigDecimal => $suma->plus((string) $fila[$clave]), BigDecimal::zero())),
            self::COLUMNAS_IMPORTE,
        ));

        return new Reporte(
            columnas: [
                Reporte::columna('fecha', 'Fecha', Formato::Dia),
                Reporte::columna('tipo', 'Tipo', Formato::Texto),
                Reporte::columna('numero', 'Serie y número', Formato::Texto),
                Reporte::columna('doc_tipo', 'Tipo doc.', Formato::Texto),
                Reporte::columna('doc_numero', 'Documento', Formato::Texto),
                Reporte::columna('cliente', 'Cliente', Formato::Texto),
                Reporte::columna('gravada', 'Base gravada'),
                Reporte::columna('igv', 'IGV'),
                Reporte::columna('exonerada', 'Exonerada'),
                Reporte::columna('inafecta', 'Inafecta'),
                Reporte::columna('ivap_base', 'Base IVAP'),
                Reporte::columna('ivap', 'IVAP'),
                Reporte::columna('icbper', 'ICBPER'),
                Reporte::columna('total', 'Total'),
                Reporte::columna('referencia', 'Modifica a', Formato::Texto),
                Reporte::columna('estado', 'Estado', Formato::Texto),
            ],
            filas: $filas,
            totales: $totales,
            resumen: [
                Reporte::dato('Comprobantes', count($filas), Formato::Entero),
                Reporte::dato('Base gravada', $totales['gravada']),
                Reporte::dato('IGV', $totales['igv']),
                Reporte::dato('Total', $totales['total']),
            ],
            nota: implode(' ', array_filter([
                $entorno === Entorno::Beta ? 'Comprobantes de prueba: no tienen valor ante SUNAT.' : null,
                $enProceso > 0 ? "{$enProceso} comprobantes siguen en proceso: espera su respuesta antes de entregar el registro." : null,
                'Anulados y rechazados van en cero. Las notas de crédito restan. Revísalo con tu contador antes de declarar.',
            ])),
        );
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, string>
     */
    private function importes(array $items, bool $resta): array
    {
        $sumas = array_fill_keys(self::COLUMNAS_IMPORTE, BigDecimal::zero());

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $base = BigDecimal::of((string) ($item['mto_valor_venta'] ?? 0));
            $impuesto = BigDecimal::of((string) ($item['igv'] ?? 0));
            $columna = match (AfectacionIgv::tryFrom((string) ($item['tip_afe_igv'] ?? ''))) {
                AfectacionIgv::Gravado => 'gravada',
                AfectacionIgv::Ivap => 'ivap_base',
                AfectacionIgv::Exonerado => 'exonerada',
                default => 'inafecta',
            };
            $sumas[$columna] = $sumas[$columna]->plus($base);

            if ($columna === 'gravada' || $columna === 'ivap_base') {
                $sumas[$columna === 'gravada' ? 'igv' : 'ivap'] = $sumas[$columna === 'gravada' ? 'igv' : 'ivap']->plus($impuesto);
            }

            $sumas['icbper'] = $sumas['icbper']->plus(BigDecimal::of((string) ($item['icbper'] ?? 0)));
            $sumas['total'] = $sumas['total']->plus($base)->plus($impuesto)->plus(BigDecimal::of((string) ($item['icbper'] ?? 0)));
        }

        return array_map(fn (BigDecimal $suma): string => Cifras::dinero((string) ($resta ? $suma->negated() : $suma)), $sumas);
    }
}
