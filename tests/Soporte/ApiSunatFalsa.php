<?php

namespace Tests\Soporte;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Imita la API de facturación con la forma y las reglas de su código: claves de
 * idempotencia, números repetidos, resúmenes y totales por línea.
 */
class ApiSunatFalsa
{
    /** @var array<int, array<string, mixed>> */
    public array $documentos = [];

    /** @var array<int, array<string, mixed>> */
    public array $tramites = [];

    /** @var array<int, string> La cuenta (API key) de cada documento: la API no la devuelve. */
    private array $cuentas = [];

    /** @var list<array{metodo: string, ruta: string, datos: array<string, mixed>}> Cambios pedidos sobre la cuenta, sus locales y sus series. */
    public array $cambios = [];

    /** Estado con el que nace un comprobante enviado a SUNAT. */
    public string $alEnviar = 'aceptado';

    /** @var list<string> Observaciones del CDR de los próximos comprobantes aceptados. */
    public array $notas = [];

    /** @var list<string> Fallas de las próximas peticiones que crean algo: timeout_antes, timeout_despues, o un código HTTP. */
    public array $fallas = [];

    /** @var array<string, array{cuerpo: string, respuesta: array<string, mixed>, estado: int}> */
    private array $claves = [];

    /**
     * Lo que responde SUNAT a la Consulta Integrada CPE, como lo arma la API
     * (SunatCpeConsultaService). Una cadena simula su error 422.
     *
     * @var array<string, mixed>|string
     */
    public array|string $cpe = [
        'encontrado' => true, 'estado_cp' => '1', 'estado_cp_descripcion' => 'ACEPTADO',
        'estado_ruc' => '00', 'estado_ruc_descripcion' => 'ACTIVO', 'cond_domi_ruc' => '00', 'cond_domi_ruc_descripcion' => 'HABIDO', 'observaciones' => [],
    ];

    /** @var list<array<string, mixed>> Consultas CPE recibidas. */
    public array $consultasCpe = [];

    /** @var array<int, array<string, mixed>> Guías de remisión creadas, por id. */
    public array $guias = [];

    /**
     * Qué responde SUNAT al consultar una guía: aceptado, rechazado,
     * sin_ticket (202, la cola de la API no la envió) o fallo_inicial (409).
     */
    public string $guiaAlConsultar = 'aceptado';

    /** @var list<int> Guías reenviadas con POST /guias-remision/{id}/enviar. */
    public array $guiasReenviadas = [];

    /** SIRE activado en la API (POST /sire/activar). */
    public bool $sireActivo = false;

    /** Mensaje con que SUNAT rechaza el token del SIRE al activar. */
    public ?string $sireRechazo = null;

    /** Al refrescar, SUNAT ya terminó (true) o sigue preparando la propuesta. */
    public bool $sireTermina = true;

    /** @var list<array<string, mixed>> Tickets de la propuesta, como los presenta la API. */
    public array $sireTickets = [];

    /** @var array<string, list<array<string, mixed>>> Comprobantes que SUNAT entrega, por periodo, al terminar. */
    public array $sireComprobantes = [];

    public static function activar(): self
    {
        $api = new self;
        ConexionFacturacion::query()->delete();
        (new ConexionFacturacion)->forceFill([
            'empresa_id' => Empresa::principal()->id,
            'base_url' => 'https://93.184.216.34/api/v1', 'api_key' => 'clave-privada', 'api_secret' => 'secreto-privado',
            'entorno' => Entorno::Beta, 'verificada_at' => now(),
        ])->save();
        Empresa::principal()->forceFill(['sincronizada_at' => now()])->save();
        // Los XML y CDR de prueba no deben quedar en la carpeta real.
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(fn (Request $peticion) => $api->responder($peticion));

        return $api;
    }

    /** Una serie de cada tipo, ya conocida por la API. */
    public static function series(Sucursal $sucursal, string $numero = '01'): void
    {
        foreach ([[TipoComprobante::Factura, 'F0'], [TipoComprobante::Boleta, 'B0'], [TipoComprobante::NotaCredito, 'FC'], [TipoComprobante::NotaCredito, 'BC']] as [$tipo, $letras]) {
            (new Serie)->forceFill([
                'sucursal_id' => $sucursal->id, 'tipo_comprobante' => $tipo, 'serie' => $letras.$numero,
                'entorno' => Entorno::Beta, 'activa' => true, 'sincronizada_at' => now(),
            ])->save();
        }
    }

    /** @param  array<string, mixed>  $sunat */
    public function responderSunat(int $id, array $sunat): void
    {
        $this->documentos[$id]['sunat'] = [...$this->documentos[$id]['sunat'], ...$sunat];
    }

    private function responder(Request $peticion): PromiseInterface
    {
        $ruta = str_replace('/api/v1', '', (string) parse_url($peticion->url(), PHP_URL_PATH));
        $crea = $peticion->method() === 'POST';
        $falla = $crea ? array_shift($this->fallas) : null;

        if ($falla === 'timeout_antes') {
            throw new ConnectionException('cURL error 28');
        }

        if ($falla !== null && $falla !== 'timeout_despues') {
            return Http::response(['estado' => 'error', 'mensaje' => 'Falla simulada', 'errores' => ['cliente.num_doc' => ['Documento no válido.']]], (int) $falla);
        }

        [$datos, $estado] = $this->conClave($peticion, fn (): array => $this->atender($peticion, $ruta));

        if ($falla === 'timeout_despues') {
            throw new ConnectionException('cURL error 28');
        }

        return is_string($datos) ? Http::response($datos, $estado) : Http::response($datos, $estado);
    }

    /**
     * @param  callable(): array{array<string, mixed>|string, int}  $atender
     * @return array{array<string, mixed>|string, int}
     */
    private function conClave(Request $peticion, callable $atender): array
    {
        $clave = $peticion->header('Idempotency-Key')[0] ?? null;

        if ($clave === null) {
            return $atender();
        }

        $previa = $this->claves[$clave] ?? null;

        if ($previa !== null) {
            return $previa['cuerpo'] === $peticion->body()
                ? [$previa['respuesta'], $previa['estado']]
                : [['estado' => 'error', 'mensaje' => 'La clave ya se usó con otro cuerpo.'], 422];
        }

        [$respuesta, $estado] = $atender();

        if (is_array($respuesta)) {
            $this->claves[$clave] = ['cuerpo' => $peticion->body(), 'respuesta' => $respuesta, 'estado' => $estado];
        }

        return [$respuesta, $estado];
    }

    /** @return array{array<string, mixed>|string, int} */
    private function atender(Request $peticion, string $ruta): array
    {
        $datos = $peticion->data();

        if (preg_match('#^/(facturas|boletas|notas-credito)$#', $ruta, $partes) === 1) {
            return $peticion->method() === 'POST' ? $this->crear($partes[1], $datos, $peticion->header('X-Api-Key')[0] ?? '') : $this->listar($partes[1], $datos);
        }

        if (preg_match('#^/(?:facturas|boletas|notas-credito)/(\d+)(?:/(\w+))?$#', $ruta, $partes) === 1) {
            $id = (int) $partes[1];

            return match ($partes[2] ?? '') {
                '' => $peticion->method() === 'PUT' ? $this->corregir($id, $datos) : $this->exito($this->conArchivos($this->documentos[$id])),
                'enviar' => $this->reenviar($id),
                'xml' => ['<?xml version="1.0"?><Invoice/>', 200],
                'cdr' => ["PK\x03\x04cdr", 200],
                'pdf' => ['%PDF-1.4 '.($datos['formato'] ?? ''), 200],
                default => [['estado' => 'error', 'mensaje' => 'No existe'], 404],
            };
        }

        if (preg_match('#^/(empresa|sucursales|series)(?:/(\d+))?$#', $ruta, $partes) === 1) {
            return $this->cuenta($peticion->method(), $partes[1], isset($partes[2]) ? (int) $partes[2] : null, $ruta, $datos);
        }

        return match (true) {
            $ruta === '/resumenes' => $this->resumir($datos),
            $ruta === '/anulaciones' => $this->baja($datos),
            $ruta === '/consultar-cpe' && $peticion->method() === 'GET' => $this->consultarCpe($datos),
            str_starts_with($ruta, '/sire/') => $this->sire($peticion->method(), $ruta, $datos),
            $ruta === '/guias-remision' && $peticion->method() === 'POST' => $this->crearGuia($datos),
            preg_match('#^/guias-remision/(\d+)/(estado|enviar|pdf)$#', $ruta, $partes) === 1 => $this->guia((int) $partes[1], $partes[2]),
            preg_match('#^/(?:resumenes|anulaciones)/(\d+)/estado$#', $ruta, $partes) === 1 => $this->estadoTramite((int) $partes[1]),
            default => [['estado' => 'error', 'mensaje' => "Ruta no simulada: {$ruta}"], 404],
        };
    }

    /**
     * La cuenta, sus locales y sus series, tal como los dejó este sistema.
     *
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function cuenta(string $metodo, string $recurso, ?int $id, string $ruta, array $datos): array
    {
        if ($metodo !== 'GET') {
            $this->cambios[] = ['metodo' => $metodo, 'ruta' => $ruta, 'datos' => $datos];

            return $this->exito($metodo === 'POST' && $recurso === 'sucursales' ? ['id' => 900 + count($this->cambios), 'cod_local' => $datos['cod_local'] ?? null] : []);
        }

        $empresa = Empresa::principal();

        return $this->exito(match ($recurso) {
            'empresa' => ['ruc' => $empresa->ruc, 'entorno' => 'beta', 'tax_regime' => $empresa->regimen?->value, 'tasa_igv_vigente' => (float) $empresa->igv_tasa],
            'sucursales' => Sucursal::query()->orderBy('id')->get()->map(fn (Sucursal $sucursal): array => ['id' => $sucursal->id, 'cod_local' => $sucursal->cod_local])->all(),
            default => Serie::query()->with('sucursal')->whereNotNull('sincronizada_at')->orderBy('id')->get()->map(fn (Serie $serie): array => [
                'id' => $serie->id, 'tipo_documento' => $serie->tipo_comprobante->value, 'serie' => $serie->serie, 'correlativo' => $serie->ultimo_correlativo,
                'sucursal' => ['cod_local' => $serie->sucursal->cod_local], 'activo' => $serie->activa,
            ])->all(),
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function crear(string $tipo, array $datos, string $cuenta): array
    {
        // Como la API real, cada cuenta (un RUC) tiene su propia numeración.
        foreach ($this->documentos as $id => $documento) {
            if ([$this->cuentas[$id], $documento['tipo'], $documento['serie'], $documento['correlativo']] === [$cuenta, $tipo, $datos['serie'], $datos['correlativo']]) {
                return [['estado' => 'error', 'mensaje' => 'Datos no válidos', 'errores' => ['correlativo' => ['El número ya existe.']]], 422];
            }
        }

        // Como StoreInvoiceRequest: la detracción lleva bien, porcentaje, cuenta y monto.
        foreach (['cod_bien', 'porcentaje', 'cta_banco', 'monto'] as $campo) {
            if (isset($datos['detraccion']) && ! isset($datos['detraccion'][$campo])) {
                return [['estado' => 'error', 'mensaje' => 'Datos no válidos', 'errores' => ["detraccion.{$campo}" => ['Es obligatorio.']]], 422];
            }
        }

        $total = array_sum(array_map(fn (array $item): float => $item['mto_valor_venta'] + $item['igv'] + ($item['icbper'] ?? 0), $datos['items']));
        $id = count($this->documentos) + 101;
        $this->cuentas[$id] = $cuenta;
        $this->documentos[$id] = [
            'id' => $id, 'tipo' => $tipo, 'serie' => $datos['serie'], 'correlativo' => $datos['correlativo'],
            'fecha_emision' => $datos['fecha_emision'], 'cliente' => $datos['cliente'], 'totales' => ['total' => round($total, 2)],
            'sunat' => ['estado' => ($datos['solo_registro'] ?? false) ? 'pendiente' : $this->alEnviar, 'codigo' => null, 'descripcion' => null, 'notas' => ($datos['solo_registro'] ?? false) ? [] : $this->notas],
            'solicitud' => $datos,
        ];

        return $this->exito($this->conArchivos($this->documentos[$id]), 201);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{array<string, mixed>, int}
     */
    private function listar(string $tipo, array $filtros): array
    {
        return $this->exito(['datos' => array_values(array_filter(
            $this->documentos,
            fn (array $documento): bool => $documento['tipo'] === $tipo && $documento['serie'] === $filtros['serie']
                && $documento['correlativo'] >= (int) $filtros['correlativo_desde'] && $documento['correlativo'] <= (int) $filtros['correlativo_hasta'],
        )), 'paginacion' => []]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function corregir(int $id, array $datos): array
    {
        $this->documentos[$id]['cliente'] = $datos['cliente'];

        return $this->reenviar($id);
    }

    /** @return array{array<string, mixed>, int} */
    private function reenviar(int $id): array
    {
        if ($this->documentos[$id]['sunat']['estado'] === 'aceptado') {
            return [['estado' => 'error', 'mensaje' => 'Ya fue aceptada por SUNAT.'], 422];
        }

        $this->responderSunat($id, ['estado' => $this->alEnviar]);

        return $this->exito([...$this->conArchivos($this->documentos[$id]), 'sunat' => ['estado' => 'enviado']]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function resumir(array $datos): array
    {
        $anula = isset($datos['anular']);
        $enCurso = array_merge(...array_column($this->tramites, 'ids'), ...[[]]);
        $ids = $anula
            ? array_column($datos['anular'], 'id')
            : array_keys(array_filter($this->documentos, fn (array $documento, int $id): bool => $documento['tipo'] === 'boletas'
                && $documento['sunat']['estado'] === 'pendiente'
                && str_starts_with($documento['fecha_emision'], $datos['fecha_resumen'])
                && ! in_array($id, $enCurso, true), ARRAY_FILTER_USE_BOTH));

        if ($ids === []) {
            return [['estado' => 'error', 'mensaje' => 'No hay boletas pendientes para la fecha.'], 422];
        }

        return $this->tramite('RC', $ids, $anula, ['id_resumen']);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function baja(array $datos): array
    {
        $detalle = $datos['detalles'][0];
        $ids = array_keys(array_filter($this->documentos, fn (array $documento): bool => $documento['serie'] === $detalle['serie'] && (string) $documento['correlativo'] === $detalle['correlativo']));

        return $this->tramite('RA', $ids, true, ['id_anulacion']);
    }

    /**
     * @param  list<int>  $ids
     * @param  array{string}  $campo
     * @return array{array<string, mixed>, int}
     */
    private function tramite(string $prefijo, array $ids, bool $anula, array $campo): array
    {
        $id = count($this->tramites) + 901;
        $this->tramites[$id] = ['ids' => $ids, 'anula' => $anula, 'estado' => 'enviado', 'descripcion' => null];

        foreach ($anula ? $ids : [] as $documento) {
            $this->responderSunat($documento, ['estado' => 'anulacion_en_proceso']);
        }

        return $this->exito([
            $campo[0] => $id, 'identifier' => "{$prefijo}-20261221-{$id}", 'estado_sunat' => 'enviado', 'restantes' => 0,
            'documentos' => array_map(fn (int $documento): array => ['id' => $documento, 'estado_sunat' => 'pendiente'], $ids),
        ], 201);
    }

    /** SUNAT responde al ticket de un resumen o de una baja. */
    public function resolver(int $id, string $estado, ?string $descripcion = null): void
    {
        $this->tramites[$id] = [...$this->tramites[$id], 'estado' => $estado, 'descripcion' => $descripcion];
        $aceptado = $estado === 'aceptado';

        foreach ($this->tramites[$id]['ids'] as $documento) {
            $this->responderSunat($documento, ['estado' => match (true) {
                $this->tramites[$id]['anula'] => $aceptado ? 'anulado' : 'aceptado',
                default => $estado,
            }]);
        }
    }

    /** @return array{array<string, mixed>, int} */
    private function estadoTramite(int $id): array
    {
        return $this->exito([
            'estado_sunat' => $this->tramites[$id]['estado'], 'codigo_sunat' => null, 'descripcion_sunat' => $this->tramites[$id]['descripcion'],
            'documentos' => array_map(fn (int $documento): array => ['id' => $documento, 'estado_sunat' => $this->documentos[$documento]['sunat']['estado']], $this->tramites[$id]['ids']),
        ]);
    }

    /**
     * Como la API: la dirección de cada archivo solo cuando lo tiene. Las boletas
     * del resumen no tienen CDR propio: SUNAT responde al resumen.
     *
     * @param  array<string, mixed>  $documento
     * @return array<string, mixed>
     */
    private function conArchivos(array $documento): array
    {
        $base = "https://93.184.216.34/api/v1/{$documento['tipo']}/{$documento['id']}";
        $respondida = in_array($documento['sunat']['estado'] ?? null, ['aceptado', 'rechazado'], true) && ! ($documento['solicitud']['solo_registro'] ?? false);

        return [...$documento, 'archivos' => ['xml' => "{$base}/xml", 'cdr' => $respondida ? "{$base}/cdr" : null, 'pdf' => "{$base}/pdf"]];
    }

    /**
     * Con las reglas de StoreDispatchGuideRequest que tocan a una guía
     * remitente con transporte privado: traslado entre establecimientos
     * (motivo 04) o venta (01), con el indicador M1L o vehículo y conductor.
     *
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function crearGuia(array $datos): array
    {
        $m1l = in_array('SUNAT_Envio_IndicadorTrasladoVehiculoM1L', (array) ($datos['indicadores'] ?? []), true);
        $errores = array_filter([
            'serie' => preg_match('/^T[A-Z0-9]{3}$/', (string) ($datos['serie'] ?? '')) === 1 ? null : 'Aún no tienes ninguna serie registrada para guías de remisión.',
            'destinatario.num_doc' => ($datos['cod_traslado'] ?? null) === '04' && data_get($datos, 'destinatario.num_doc') !== Empresa::principal()->ruc ? 'Para el motivo 04 el destinatario debe ser el mismo emisor.' : null,
            'destinatario.tipo_doc' => in_array(data_get($datos, 'destinatario.tipo_doc'), ['1', '4', '6', '7'], true) ? null : 'El tipo de documento del destinatario no es válido.',
            'destinatario.num_doc_emisor' => ($datos['cod_traslado'] ?? null) === '01' && data_get($datos, 'destinatario.num_doc') === Empresa::principal()->ruc ? 'Para el motivo 01 el destinatario no puede ser el mismo emisor (remitente).' : null,
            'vehiculo' => ($datos['mod_traslado'] ?? null) === '02' && ! $m1l && preg_match('/^[A-Z0-9]{6,8}$/', (string) data_get($datos, 'vehiculo.placa')) !== 1 ? 'El vehículo es requerido para transporte privado.' : null,
            'vehiculo.placa' => isset($datos['vehiculo']) && preg_match('/^[A-Z0-9]{6,8}$/', (string) data_get($datos, 'vehiculo.placa')) !== 1 ? 'Placa inválida.' : null,
            'conductor' => ($datos['mod_traslado'] ?? null) === '02' && ! $m1l && blank(data_get($datos, 'conductor.licencia')) ? 'Al menos un conductor es requerido para transporte privado.' : null,
            'doc_relacionado' => isset($datos['doc_relacionado']) && (! array_is_list($datos['doc_relacionado']) || blank(data_get($datos, 'doc_relacionado.0.numero'))) ? 'Documento relacionado inválido.' : null,
            'peso_total' => is_numeric($datos['peso_total'] ?? null) && $datos['peso_total'] > 0 ? null : 'El peso es obligatorio.',
            'items' => is_array($datos['items'] ?? null) && $datos['items'] !== [] ? null : 'Faltan los ítems.',
            'partida_ubigeo' => strlen((string) ($datos['partida_ubigeo'] ?? '')) === 6 && strlen((string) ($datos['llegada_ubigeo'] ?? '')) === 6 ? null : 'El ubigeo tiene 6 dígitos.',
        ]);

        if ($errores !== []) {
            return [['estado' => 'error', 'mensaje' => 'Error de validación', 'errores' => array_map(fn (string $error): array => [$error], $errores)], 422];
        }

        $id = count($this->guias) + 1;
        $this->guias[$id] = ['id' => $id, 'serie' => $datos['serie'], 'correlativo' => $datos['correlativo'], 'solicitud' => $datos, 'sunat' => ['estado' => 'enviado', 'codigo' => null, 'descripcion' => null]];

        return [['estado' => 'exito', 'mensaje' => 'Guía de remisión creada y encolada para envío a SUNAT.', 'datos' => $this->guias[$id]], 201];
    }

    /** @return array{array<string, mixed>|string, int} */
    private function guia(int $id, string $accion): array
    {
        if (! isset($this->guias[$id])) {
            return [['estado' => 'error', 'mensaje' => 'No existe'], 404];
        }

        if ($accion === 'pdf') {
            return ['%PDF-1.4 guia', 200];
        }

        if ($accion === 'enviar') {
            $this->guiasReenviadas[] = $id;
            $this->guiaAlConsultar = 'aceptado';

            return $this->exito($this->guias[$id]);
        }

        return match ($this->guiaAlConsultar) {
            'sin_ticket' => [['estado' => 'pendiente', 'mensaje' => 'La guía todavía no tiene ticket SUNAT.'], 202],
            'fallo_inicial' => [['estado' => 'error', 'mensaje' => 'La guía no tiene ticket SUNAT porque el envío inicial falló antes de recibir ticket.'], 409],
            default => $this->exito($this->guias[$id] = [...$this->guias[$id], 'sunat' => $this->guiaAlConsultar === 'aceptado'
                ? ['estado' => 'aceptado', 'codigo' => '0', 'descripcion' => 'La Guía de Remisión ha sido aceptada']
                : ['estado' => 'rechazado', 'codigo' => '2554', 'descripcion' => 'El destinatario no corresponde al motivo de traslado']]),
        };
    }

    /**
     * Con las reglas de validación de CpeConsultaController.
     *
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function consultarCpe(array $datos): array
    {
        $valida = in_array($datos['tipo_doc'] ?? null, ['01', '03', '04', '07', '08', 'R1', 'R7'], true)
            && is_string($datos['serie'] ?? null) && strlen($datos['serie']) <= 4
            && ctype_digit((string) ($datos['correlativo'] ?? '')) && (int) $datos['correlativo'] >= 1
            && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) ($datos['fecha_emision'] ?? '')) === 1
            && is_numeric($datos['monto'] ?? null)
            && (! isset($datos['ruc_emisor']) || strlen((string) $datos['ruc_emisor']) === 11);

        if (! $valida) {
            return [['estado' => 'error', 'mensaje' => 'Datos inválidos'], 422];
        }

        $this->consultasCpe[] = $datos;

        return is_string($this->cpe)
            ? [['estado' => 'error', 'mensaje' => $this->cpe], 422]
            : $this->exito([...$this->cpe, 'consultado_por_ruc' => '20000000001', ...$datos]);
    }

    /**
     * El SIRE, como lo arma la API: activación, ticket de la propuesta y
     * comprobantes que guarda al descargar el archivo de SUNAT.
     *
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function sire(string $metodo, string $ruta, array $datos): array
    {
        if ($ruta === '/sire/activar' && $metodo === 'POST') {
            if ($this->sireRechazo !== null) {
                return [['estado' => 'error', 'mensaje' => $this->sireRechazo, 'errores' => ['sunat_code' => 'invalid_client']], 401];
            }

            $this->sireActivo = true;

            return $this->exito(['sire_enabled' => true]);
        }

        if (! $this->sireActivo) {
            return [['estado' => 'error', 'mensaje' => 'SIRE no está activado para esta empresa. Llama primero a POST /v1/sire/activar con credenciales válidas.', 'codigo_error' => 'sire_no_activado'], 403];
        }

        if (preg_match('#^/sire/rce/(\d{6})/propuesta$#', $ruta, $partes) === 1 && $metodo === 'GET') {
            $ticket = ['num_ticket' => '2026'.str_pad((string) (count($this->sireTickets) + 1), 8, '0', STR_PAD_LEFT), 'per_tributario' => $partes[1], 'cod_proceso' => '10',
                'estado' => '01', 'estado_descripcion' => 'Pendiente', 'finalizado' => false, 'exitoso' => false, 'archivo_disponible' => false, 'cnt_cp_informados' => null, 'created_at' => now()->toIso8601String()];
            array_unshift($this->sireTickets, $ticket);

            return $this->exito(['num_ticket' => $ticket['num_ticket'], 'per_tributario' => $partes[1], 'estado' => '01'], 202);
        }

        if ($ruta === '/sire/tickets' && $metodo === 'GET') {
            $lista = array_values(array_filter($this->sireTickets, fn (array $ticket): bool => $ticket['per_tributario'] === ($datos['per_tributario'] ?? null) && $ticket['cod_proceso'] === ($datos['cod_proceso'] ?? null)));

            return $this->exito(['data' => array_slice($lista, 0, (int) ($datos['por_pagina'] ?? 20)), 'current_page' => 1, 'last_page' => 1]);
        }

        if (preg_match('#^/sire/tickets/(\d+)/refrescar$#', $ruta, $partes) === 1 && $metodo === 'POST') {
            foreach ($this->sireTickets as &$ticket) {
                if ($ticket['num_ticket'] === $partes[1] && ! $ticket['finalizado'] && $this->sireTermina) {
                    $ticket = [...$ticket, 'estado' => '05', 'estado_descripcion' => 'Terminado', 'finalizado' => true, 'exitoso' => true, 'archivo_disponible' => true,
                        'cnt_cp_informados' => count($this->sireComprobantes[$ticket['per_tributario']] ?? [])];
                }

                if ($ticket['num_ticket'] === $partes[1]) {
                    return $this->exito($ticket);
                }
            }

            return [['estado' => 'error', 'mensaje' => 'No encontrado'], 404];
        }

        if (preg_match('#^/sire/rce/(\d{6})/comprobantes$#', $ruta, $partes) === 1 && $metodo === 'GET') {
            $listo = array_filter($this->sireTickets, fn (array $ticket): bool => $ticket['per_tributario'] === $partes[1] && $ticket['exitoso']) !== [];
            $filas = $listo ? ($this->sireComprobantes[$partes[1]] ?? []) : [];
            $porPagina = (int) ($datos['por_pagina'] ?? 50);
            $pagina = (int) ($datos['page'] ?? 1);

            return $this->exito(['totales' => ['total_comprobantes' => count($filas)], 'comprobantes' => [
                'data' => array_slice($filas, ($pagina - 1) * $porPagina, $porPagina), 'current_page' => $pagina, 'last_page' => max(1, (int) ceil(count($filas) / $porPagina)),
            ]]);
        }

        return [['estado' => 'error', 'mensaje' => "Ruta no simulada: {$ruta}"], 404];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{array<string, mixed>, int}
     */
    private function exito(array $datos, int $estado = 200): array
    {
        return [['estado' => 'exito', 'mensaje' => 'OK', 'datos' => $datos], $estado];
    }
}
