<?php

namespace App\Modules\Compras\Services;

use App\Modules\Compras\Enums\ComprobanteCompra;
use App\Modules\Compras\Models\Compra;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Support\Dinero;
use Carbon\CarbonImmutable;

/**
 * Cruza las compras registradas de un mes con las que SUNAT tiene en la
 * propuesta del Registro de Compras (SIRE), que arma con lo que los
 * proveedores emitieron a tu RUC. Solo muestra lo que la API devolvió.
 */
class ConciliacionSire
{
    /** Tipos que SUNAT anota en el Registro de Compras y este sistema registra. */
    private const array TIPOS = ['01', '03', '12'];

    public function __construct(private readonly ApiSunatClient $api) {}

    /** @return list<array{valor: string, etiqueta: string}> Los últimos 12 meses, del más reciente. */
    public static function periodos(): array
    {
        $mes = CarbonImmutable::today()->startOfMonth();

        return array_map(function (int $atras) use ($mes): array {
            $periodo = $mes->subMonths($atras);

            return ['valor' => $periodo->format('Ym'), 'etiqueta' => ucfirst($periodo->settings(['locale' => 'es'])->isoFormat('MMMM YYYY'))];
        }, range(0, 11));
    }

    /** El mes pasado: el que se declara. */
    public static function periodoPredeterminado(): string
    {
        return CarbonImmutable::today()->startOfMonth()->subMonth()->format('Ym');
    }

    /**
     * Cómo va la consulta del periodo y, si SUNAT ya respondió, el cruce.
     *
     * @return array<string, mixed>
     */
    public function estado(string $periodo): array
    {
        $conexion = $this->conexion();

        if ($conexion === null) {
            return ['estado' => 'sin_conexion'];
        }

        try {
            $ticket = $this->api->ultimoTicketSire($conexion, $periodo);

            // Mientras SUNAT la prepara, se le pregunta de nuevo al abrir.
            if ($ticket !== null && ($ticket['finalizado'] ?? false) !== true && is_string($ticket['num_ticket'] ?? null)) {
                $ticket = $this->api->refrescarTicketSire($conexion, $ticket['num_ticket']);
            }

            $sunat = $this->api->comprobantesSire($conexion, $periodo);
        } catch (FallaDeFacturacion $falla) {
            return $this->sinActivar($falla) ? ['estado' => 'sin_pedir'] : ['estado' => 'error', 'mensaje' => $falla->getMessage()];
        }

        $pedido = $ticket === null ? null : [
            'ticket' => (string) ($ticket['num_ticket'] ?? ''),
            'pedido_el' => $ticket['created_at'] ?? null,
        ];

        return match (true) {
            $ticket === null && $sunat === [] => ['estado' => 'sin_pedir'],
            $ticket !== null && ($ticket['finalizado'] ?? false) !== true => ['estado' => 'preparando', ...$pedido],
            $ticket !== null && ($ticket['exitoso'] ?? false) !== true => [
                'estado' => 'fallida',
                'mensaje' => is_string($ticket['estado_descripcion'] ?? null) ? $ticket['estado_descripcion'] : null,
                ...$pedido,
            ],
            // Terminó, pero la API aún guarda el archivo que SUNAT entregó.
            $sunat === [] && (int) ($ticket['cnt_cp_informados'] ?? 0) > 0 => ['estado' => 'preparando', ...$pedido],
            default => ['estado' => 'lista', ...($pedido ?? []), ...$this->cruzar($periodo, $sunat)],
        };
    }

    /**
     * Pide a SUNAT la propuesta del periodo. La respuesta llega después.
     *
     * @throws FallaDeFacturacion
     */
    public function pedir(string $periodo): void
    {
        $conexion = $this->conexion()
            ?? throw new FallaDeFacturacion('Primero conecta la API de facturación en Configuración.', TipoFalla::Datos);

        try {
            $this->api->activarSire($conexion);
        } catch (FallaDeFacturacion $falla) {
            throw $falla->tipo === TipoFalla::Incierta ? $falla : new FallaDeFacturacion(
                'SUNAT no dio acceso al SIRE. En la API deben estar tu usuario secundario SOL y las credenciales de API SUNAT (client_id y client_secret) con permiso para el SIRE. '.$falla->getMessage(),
                $falla->tipo,
            );
        }

        $this->api->pedirPropuestaSire($conexion, $periodo);
    }

    /**
     * @param  list<array<string, mixed>>  $sunat
     * @return array{resumen: array<string, mixed>, filas: list<array<string, mixed>>}
     */
    public function cruzar(string $periodo, array $sunat): array
    {
        $inicio = CarbonImmutable::createFromFormat('!Ym', $periodo) ?: CarbonImmutable::today()->startOfMonth();

        $compras = Compra::query()
            ->with(['proveedor', 'sucursal'])
            ->whereNotNull('vigente')
            ->whereIn('tipo_comprobante', array_map(ComprobanteCompra::from(...), self::TIPOS))
            ->whereBetween('fecha', [$inicio->toDateString(), $inicio->endOfMonth()->toDateString()])
            ->get()
            ->keyBy(fn (Compra $compra): string => self::clave((string) $compra->proveedor->num_doc, $compra->tipo_comprobante->value, (string) $compra->serie, (string) $compra->numero));

        $filas = [];
        $igvSinRegistrar = Dinero::cero();

        foreach ($sunat as $comprobante) {
            $tipo = (string) ($comprobante['cod_tipo_cdp'] ?? '');
            $clave = self::clave((string) ($comprobante['num_doc_proveedor'] ?? ''), $tipo, (string) ($comprobante['num_serie_cdp'] ?? ''), (string) ($comprobante['num_cdp'] ?? ''));
            $compra = $compras->pull($clave);
            $totalSunat = Dinero::redondear(is_numeric($comprobante['mto_total'] ?? null) ? (string) $comprobante['mto_total'] : '0');
            $enSoles = ($comprobante['cod_moneda'] ?? 'PEN') === 'PEN';

            $situacion = match (true) {
                $compra === null => 'falta',
                $enSoles && ! Dinero::de($compra->total)->esIgualA($totalSunat) => 'diferencia',
                default => 'coincide',
            };

            if ($situacion === 'falta' && is_numeric($comprobante['mto_igv'] ?? null)) {
                $igvSinRegistrar = $igvSinRegistrar->sumar(Dinero::redondear((string) $comprobante['mto_igv']));
            }

            $filas[] = [
                'situacion' => $situacion,
                'tipo' => $tipo,
                'documento' => strtoupper((string) ($comprobante['num_serie_cdp'] ?? '')).'-'.ltrim((string) ($comprobante['num_cdp'] ?? ''), '0'),
                'proveedor' => (string) ($comprobante['razon_social_proveedor'] ?? ''),
                'ruc' => (string) ($comprobante['num_doc_proveedor'] ?? ''),
                'fecha' => substr((string) ($comprobante['fec_emision'] ?? ''), 0, 10),
                'moneda' => (string) ($comprobante['cod_moneda'] ?? 'PEN'),
                'total_sunat' => (string) $totalSunat,
                'total_sistema' => $compra?->total,
                'compra_id' => $compra?->id,
                'sucursal' => $compra?->sucursal->nombre,
            ];
        }

        foreach ($compras as $compra) {
            $filas[] = [
                'situacion' => 'no_esta',
                'tipo' => $compra->tipo_comprobante->value,
                'documento' => strtoupper((string) $compra->serie).'-'.ltrim((string) $compra->numero, '0'),
                'proveedor' => $compra->proveedor->nombre,
                'ruc' => (string) $compra->proveedor->num_doc,
                'fecha' => $compra->fecha->toDateString(),
                'moneda' => 'PEN',
                'total_sunat' => null,
                'total_sistema' => $compra->total,
                'compra_id' => $compra->id,
                'sucursal' => $compra->sucursal->nombre,
            ];
        }

        $orden = ['falta' => 0, 'diferencia' => 1, 'no_esta' => 2, 'coincide' => 3];
        usort($filas, fn (array $a, array $b): int => [$orden[$a['situacion']], $a['fecha']] <=> [$orden[$b['situacion']], $b['fecha']]);
        $cuenta = array_count_values(array_column($filas, 'situacion'));

        return [
            'resumen' => [
                'coincide' => $cuenta['coincide'] ?? 0,
                'falta' => $cuenta['falta'] ?? 0,
                'diferencia' => $cuenta['diferencia'] ?? 0,
                'no_esta' => $cuenta['no_esta'] ?? 0,
                'igv_sin_registrar' => (string) $igvSinRegistrar,
            ],
            'filas' => $filas,
        ];
    }

    /** RUC, tipo, serie y número sin ceros a la izquierda: así se escriben distinto y son el mismo. */
    private static function clave(string $ruc, string $tipo, string $serie, string $numero): string
    {
        return implode('|', [trim($ruc), $tipo, strtoupper(trim($serie)), ltrim(trim($numero), '0')]);
    }

    private function conexion(): ?ConexionFacturacion
    {
        return ConexionFacturacion::deEmpresa(Empresa::principal()->id);
    }

    /** La API responde 403 hasta que se activa el SIRE: aún no se pidió nada. */
    private function sinActivar(FallaDeFacturacion $falla): bool
    {
        return $falla->http === 403 && str_contains($falla->getMessage(), 'SIRE no está activado');
    }
}
