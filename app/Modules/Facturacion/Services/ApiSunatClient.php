<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\AnulacionElectronica;
use App\Modules\Facturacion\Models\ApiLog;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Rules\UrlDeApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Único punto de salida hacia la API de facturación. Nunca se llama dentro de
 * una transacción.
 */
class ApiSunatClient
{
    private const int LARGO_LOG = 20_000;

    /** Código de proceso de SUNAT para exportar la propuesta del RCE. */
    private const string SIRE_EXPORTAR_PROPUESTA = '10';

    /** Tope de páginas de 200 comprobantes: 10 000 en un mes. */
    private const int SIRE_PAGINAS = 50;

    /** Campos que nunca quedan en el registro de llamadas. */
    private const array SECRETOS = ['sol_pass', 'client_secret', 'contrasena_certificado', 'api_key', 'api_secret', 'token'];

    /**
     * Da de alta una empresa en la API (endpoint público). Devuelve sus
     * credenciales: el secreto no se puede volver a consultar.
     *
     * @param  array<string, scalar|null>  $datos
     * @return array<string, mixed>
     */
    public function registrar(string $baseUrl, array $datos, UploadedFile $certificado): array
    {
        return $this->enviar($this->publica($baseUrl), 'POST', '/registro', array_filter($datos, fn ($valor): bool => $valor !== null && $valor !== ''), archivos: ['certificado' => $certificado], sensible: true);
    }

    /** @return array<array-key, mixed> Planes de la API (endpoint público). */
    public function planes(string $baseUrl): array
    {
        return $this->enviar($this->publica($baseUrl), 'GET', '/planes');
    }

    /** Pide que la API envíe al correo de la empresa un código para recuperar sus credenciales. */
    public function solicitarRecuperacion(string $baseUrl, string $ruc): void
    {
        $this->enviar($this->publica($baseUrl), 'POST', '/credenciales/recuperar', ['ruc' => $ruc]);
    }

    /** @return array<string, mixed> Credenciales nuevas a cambio del código recibido por correo. */
    public function verificarRecuperacion(string $baseUrl, string $token): array
    {
        return $this->enviar($this->publica($baseUrl), 'POST', '/credenciales/recuperar/verificar', ['token' => $token], sensible: true);
    }

    /** @return array<string, mixed> Las anteriores dejan de servir en cuanto responde. */
    public function regenerarCredenciales(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'POST', '/empresa/credenciales/regenerar', sensible: true);
    }

    public function subirCertificado(ConexionFacturacion $conexion, UploadedFile $certificado, ?string $contrasena): void
    {
        $this->enviar($conexion, 'POST', '/empresa/certificado', array_filter(['contrasena_certificado' => $contrasena]), archivos: ['certificado' => $certificado], sensible: true);
    }

    /** @return array<string, mixed> */
    public function subirLogo(ConexionFacturacion $conexion, UploadedFile $logo): array
    {
        return $this->enviar($conexion, 'POST', '/empresa/logo', archivos: ['logo' => $logo]);
    }

    /** @return array<string, mixed> */
    public function empresa(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/empresa');
    }

    /** @param  array<string, mixed>  $datos */
    public function actualizarEmpresa(ConexionFacturacion $conexion, array $datos): void
    {
        $this->enviar($conexion, 'PUT', '/empresa', $datos, sensible: isset($datos['sol_pass']) || isset($datos['client_secret']));
    }

    /** @return array<array-key, mixed> */
    public function sucursales(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/sucursales');
    }

    /** @return array<string, mixed> */
    public function crearSucursal(ConexionFacturacion $conexion, Sucursal $sucursal): array
    {
        return $this->enviar($conexion, 'POST', '/sucursales', array_filter([
            'nombre' => $sucursal->nombre,
            'cod_local' => $sucursal->cod_local,
            'direccion' => $sucursal->direccion,
            'ubigeo' => $sucursal->ubigeo,
            'telefono' => $sucursal->telefono === null ? null : Str::limit($sucursal->telefono, 20, ''),
        ]));
    }

    /** @param  array<string, mixed>  $datos  Solo lo que cambia: el código de local no se puede cambiar. */
    public function actualizarSucursal(ConexionFacturacion $conexion, int $id, array $datos): void
    {
        $this->enviar($conexion, 'PUT', "/sucursales/{$id}", $datos);
    }

    /** La API la rechaza si es la principal o si aún tiene series. */
    public function eliminarSucursal(ConexionFacturacion $conexion, int $id): void
    {
        $this->enviar($conexion, 'DELETE', "/sucursales/{$id}");
    }

    /** @return array<array-key, mixed> Incluye las desactivadas: su número tampoco se puede repetir. */
    public function series(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/series?include_inactive=1');
    }

    /** @param  array{activo?: bool, correlativo?: int, sucursal_id?: int}  $datos */
    public function actualizarSerie(ConexionFacturacion $conexion, int $id, array $datos): void
    {
        $this->enviar($conexion, 'PUT', "/series/{$id}", $datos);
    }

    public function crearSerie(ConexionFacturacion $conexion, Serie $serie, int $sucursalApi): void
    {
        $this->enviar($conexion, 'POST', '/series', ['series' => [[
            'tipo' => match ($serie->tipo_comprobante) {
                TipoComprobante::Factura => 'factura',
                TipoComprobante::Boleta => 'boleta',
                TipoComprobante::NotaCredito => 'nota_credito',
                TipoComprobante::GuiaRemision => 'guia_remision',
            },
            'serie' => $serie->serie,
            'sucursal_id' => $sucursalApi,
            'correlativo_inicial' => $serie->ultimo_correlativo,
        ]]]);
    }

    /** @return array<string, mixed> */
    public function crear(ConexionFacturacion $conexion, Comprobante $comprobante): array
    {
        return $this->enviar($conexion, 'POST', $this->ruta($comprobante), $comprobante->payload, $comprobante, $comprobante->clave);
    }

    /**
     * Busca por serie y número. La API filtra las notas solo por rango.
     *
     * @return array<string, mixed>|null
     */
    public function buscar(ConexionFacturacion $conexion, Comprobante $comprobante): ?array
    {
        $numero = $comprobante->correlativo;
        $datos = $this->enviar($conexion, 'GET', $this->ruta($comprobante).'?'.Arr::query([
            'serie' => $comprobante->serie,
            'correlativo' => $numero,
            'correlativo_desde' => $numero,
            'correlativo_hasta' => $numero,
        ]), comprobante: $comprobante);

        if (! is_array($datos['datos'] ?? null)) {
            throw new FallaDeFacturacion('La API de facturación dio una respuesta que no se entiende.', TipoFalla::Incierta);
        }

        foreach ($datos['datos'] as $fila) {
            if (is_array($fila) && ($fila['serie'] ?? null) === $comprobante->serie && (int) ($fila['correlativo'] ?? 0) === $numero) {
                return $fila;
            }
        }

        return null;
    }

    /**
     * Estado de un comprobante de otro emisor en SUNAT (Consulta Integrada
     * CPE). Solo existe en producción y la API necesita sus credenciales.
     *
     * @param  array{ruc_emisor: string, tipo_doc: string, serie: string, correlativo: int, fecha_emision: string, monto: string}  $comprobante
     * @return array<string, mixed>
     */
    public function consultarCpe(ConexionFacturacion $conexion, array $comprobante): array
    {
        return $this->enviar($conexion, 'GET', 'consultar-cpe?'.Arr::query($comprobante));
    }

    /**
     * Activa el SIRE de la empresa en la API: ella pide el token a SUNAT con
     * el usuario SOL y las credenciales que tiene registradas.
     */
    public function activarSire(ConexionFacturacion $conexion): void
    {
        $this->enviar($conexion, 'POST', '/sire/activar');
    }

    /**
     * Pide a SUNAT la propuesta del Registro de Compras de un periodo. SUNAT
     * la prepara aparte: devuelve el número de ticket.
     *
     * @param  string  $periodo  aaaamm
     * @return array<string, mixed>
     */
    public function pedirPropuestaSire(ConexionFacturacion $conexion, string $periodo): array
    {
        return $this->enviar($conexion, 'GET', "/sire/rce/{$periodo}/propuesta");
    }

    /**
     * El último pedido de la propuesta de un periodo, si lo hay.
     *
     * @return array<string, mixed>|null
     */
    public function ultimoTicketSire(ConexionFacturacion $conexion, string $periodo): ?array
    {
        $datos = $this->enviar($conexion, 'GET', '/sire/tickets?'.Arr::query([
            'per_tributario' => $periodo,
            'cod_proceso' => self::SIRE_EXPORTAR_PROPUESTA,
            'por_pagina' => 1,
        ]));
        $ticket = $datos['data'][0] ?? null;

        return is_array($ticket) ? $ticket : null;
    }

    /**
     * Pregunta a SUNAT cómo va el ticket.
     *
     * @return array<string, mixed>
     */
    public function refrescarTicketSire(ConexionFacturacion $conexion, string $ticket): array
    {
        return $this->enviar($conexion, 'POST', '/sire/tickets/'.rawurlencode($ticket).'/refrescar');
    }

    /**
     * Los comprobantes de compra que SUNAT tiene del periodo, ya descargados
     * por la API. Recorre todas sus páginas.
     *
     * @return list<array<string, mixed>>
     */
    public function comprobantesSire(ConexionFacturacion $conexion, string $periodo): array
    {
        $filas = [];

        for ($pagina = 1; $pagina <= self::SIRE_PAGINAS; $pagina++) {
            $datos = $this->enviar($conexion, 'GET', "/sire/rce/{$periodo}/comprobantes?".Arr::query(['por_pagina' => 200, 'page' => $pagina]));
            $lista = $datos['comprobantes']['data'] ?? [];
            array_push($filas, ...array_values(array_filter(is_array($lista) ? $lista : [], is_array(...))));

            if ($pagina >= (int) ($datos['comprobantes']['last_page'] ?? 1)) {
                break;
            }
        }

        return $filas;
    }

    /**
     * Crea la guía de remisión remitente. La API la envía sola a SUNAT.
     *
     * @return array<string, mixed>
     */
    public function crearGuia(ConexionFacturacion $conexion, GuiaRemision $guia): array
    {
        return $this->enviar($conexion, 'POST', '/guias-remision', $guia->payload, clave: $guia->clave);
    }

    /**
     * Consulta a SUNAT, por medio de la API, cómo quedó la guía.
     *
     * @return array<string, mixed>|null Nulo si todavía no tiene ticket: SUNAT no la recibió aún.
     *
     * @throws FallaDeFacturacion Con http 409 si el envío inicial falló antes del ticket.
     */
    public function estadoGuia(ConexionFacturacion $conexion, int $id): ?array
    {
        try {
            return $this->enviar($conexion, 'GET', "/guias-remision/{$id}/estado");
        } catch (FallaDeFacturacion $falla) {
            // 202: la API todavía no la envió (su cola la tiene).
            if ($falla->http === 202) {
                return null;
            }

            throw $falla;
        }
    }

    /** Vuelve a enviarla a SUNAT, cuando el primer envío falló antes del ticket. */
    public function reenviarGuia(ConexionFacturacion $conexion, int $id): void
    {
        $this->enviar($conexion, 'POST', "/guias-remision/{$id}/enviar");
    }

    /** @return string El PDF de la guía. */
    public function pdfGuia(ConexionFacturacion $conexion, int $id): string
    {
        $contenido = $this->pedir($conexion, 'GET', "/guias-remision/{$id}/pdf", binario: true)->body();

        return str_starts_with($contenido, '%PDF') ? $contenido : throw new FallaDeFacturacion('La API de facturación entregó un archivo que no es válido.');
    }

    /** @return array<string, mixed> */
    public function documento(ConexionFacturacion $conexion, Comprobante $comprobante): array
    {
        return $this->enviar($conexion, 'GET', "{$this->ruta($comprobante)}/{$comprobante->api_id}", comprobante: $comprobante);
    }

    /** Envía a SUNAT un comprobante que la API ya tiene. */
    public function enviarDocumento(ConexionFacturacion $conexion, Comprobante $comprobante): void
    {
        $this->enviar($conexion, 'POST', "{$this->ruta($comprobante)}/{$comprobante->api_id}/enviar", comprobante: $comprobante);
    }

    /**
     * Corrige los datos del cliente de un comprobante rechazado; la API lo reenvía.
     *
     * @param  array<string, string>  $cliente
     */
    public function corregirCliente(ConexionFacturacion $conexion, Comprobante $comprobante, array $cliente): void
    {
        $this->enviar($conexion, 'PUT', "{$this->ruta($comprobante)}/{$comprobante->api_id}", ['cliente' => $cliente], $comprobante);
    }

    /**
     * @param  'xml'|'cdr'|'pdf'  $archivo
     * @return string Contenido binario.
     */
    public function archivo(ConexionFacturacion $conexion, Comprobante $comprobante, string $archivo, string $formato = ''): string
    {
        $ruta = "{$this->ruta($comprobante)}/{$comprobante->api_id}/{$archivo}".($formato === '' ? '' : '?'.Arr::query(['formato' => $formato]));
        $contenido = $this->pedir($conexion, 'GET', $ruta, comprobante: $comprobante, binario: true)->body();
        $valido = match ($archivo) {
            'pdf' => str_starts_with($contenido, '%PDF'),
            'cdr' => str_starts_with($contenido, 'PK'),
            'xml' => str_starts_with(ltrim($contenido, "\xEF\xBB\xBF \r\n\t"), '<'),
        };

        return $valido ? $contenido : throw new FallaDeFacturacion('La API de facturación entregó un archivo que no es válido.');
    }

    /** @return array<string, mixed> */
    public function crearResumen(ConexionFacturacion $conexion, ResumenDiario $resumen): array
    {
        return $this->enviar($conexion, 'POST', '/resumenes', ['fecha_resumen' => $resumen->fecha_resumen->toDateString()], clave: $resumen->clave);
    }

    /** @return array<string, mixed> */
    public function estadoResumen(ConexionFacturacion $conexion, int $id): array
    {
        return $this->enviar($conexion, 'GET', "/resumenes/{$id}/estado");
    }

    /** @return array<string, mixed> */
    public function estadoBaja(ConexionFacturacion $conexion, int $id): array
    {
        return $this->enviar($conexion, 'GET', "/anulaciones/{$id}/estado");
    }

    /**
     * Las boletas se anulan con un resumen; las facturas, con una comunicación de baja.
     *
     * @return array<string, mixed>
     */
    public function anular(ConexionFacturacion $conexion, AnulacionElectronica $anulacion): array
    {
        $comprobante = $anulacion->comprobante;
        $fecha = $comprobante->fecha_emision->toDateString();

        return $comprobante->tipo === TipoComprobante::Boleta
            ? $this->enviar($conexion, 'POST', '/resumenes', [
                'fecha_resumen' => $fecha,
                'anular' => [['id' => $comprobante->api_id, 'motivo' => $anulacion->motivo]],
            ], $comprobante, $anulacion->clave)
            : $this->enviar($conexion, 'POST', '/anulaciones', [
                'fecha_generacion' => $fecha,
                'fecha_comunicacion' => $anulacion->created_at->toDateString(),
                'detalles' => [[
                    'tipo_documento' => $comprobante->tipo->value,
                    'serie' => $comprobante->serie,
                    'correlativo' => (string) $comprobante->correlativo,
                    'motivo' => $anulacion->motivo,
                ]],
            ], $comprobante, $anulacion->clave);
    }

    private function ruta(Comprobante $comprobante): string
    {
        return match ($comprobante->tipo) {
            TipoComprobante::Factura => '/facturas',
            TipoComprobante::Boleta => '/boletas',
            TipoComprobante::NotaCredito => '/notas-credito',
            TipoComprobante::GuiaRemision => throw new \LogicException('Una guía de remisión no es un comprobante de pago.'),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  string|null  $clave  Con la misma clave y el mismo cuerpo, la API repite su respuesta.
     * @param  array<string, UploadedFile>  $archivos
     * @return array<string, mixed> El contenido de `datos` en la respuesta.
     */
    private function enviar(ConexionFacturacion $conexion, string $metodo, string $ruta, array $datos = [], ?Comprobante $comprobante = null, ?string $clave = null, array $archivos = [], bool $sensible = false): array
    {
        $contenido = $this->pedir($conexion, $metodo, $ruta, $datos, $comprobante, $clave, archivos: $archivos, sensible: $sensible)->json('datos');

        return is_array($contenido) ? $contenido : [];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, UploadedFile>  $archivos  Con archivos, la petición va como formulario.
     * @param  bool  $sensible  La respuesta trae credenciales: no se guarda en el registro.
     */
    private function pedir(ConexionFacturacion $conexion, string $metodo, string $ruta, array $datos = [], ?Comprobante $comprobante = null, ?string $clave = null, bool $binario = false, array $archivos = [], bool $sensible = false): Response
    {
        if (! UrlDeApi::esSegura($conexion->base_url)) {
            throw new FallaDeFacturacion('La dirección de la API de facturación no es válida.');
        }

        // Se conecta a la IP que se acaba de revisar, no a la que el nombre resuelva después.
        $ip = app()->isLocal() ? null : UrlDeApi::ipPublica($conexion->base_url);
        $fijar = $ip === null ? [] : ['curl' => [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', parse_url($conexion->base_url, PHP_URL_HOST), parse_url($conexion->base_url, PHP_URL_PORT) ?? 443, str_contains($ip, ':') ? "[{$ip}]" : $ip)]]];

        $inicio = hrtime(true);
        $respuesta = null;

        try {
            $peticion = Http::baseUrl($conexion->base_url)
                ->withHeaders(array_filter(['X-Api-Key' => $conexion->api_key, 'X-Api-Secret' => $conexion->api_secret, 'Idempotency-Key' => $clave]))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(30)
                ->withOptions($fijar)
                ->withoutRedirecting();

            foreach ($archivos as $campo => $archivo) {
                $peticion->attach($campo, (string) $archivo->getContent(), $archivo->getClientOriginalName());
            }

            $respuesta = $peticion->send($metodo, $ruta, match (true) {
                $archivos !== [] => ['multipart' => $datos],
                $datos === [] => [],
                default => ['json' => $datos],
            });
        } catch (ConnectionException) {
            throw new FallaDeFacturacion('La API de facturación no respondió. Revisa la dirección o vuelve a intentarlo.', TipoFalla::Incierta);
        } finally {
            ApiLog::query()->create([
                'comprobante_id' => $comprobante?->id,
                'metodo' => $metodo,
                'ruta' => $ruta,
                'http_status' => $respuesta?->status(),
                'duracion_ms' => intdiv(hrtime(true) - $inicio, 1_000_000),
                'solicitud' => $datos === [] && $archivos === [] ? null : Str::limit((string) json_encode([...$this->censurar($datos), ...array_map(fn (UploadedFile $archivo): string => "[archivo {$archivo->getClientOriginalName()}]", $archivos)], JSON_UNESCAPED_UNICODE), self::LARGO_LOG),
                'respuesta' => match (true) {
                    $respuesta === null, $binario && $respuesta->successful() => null,
                    $sensible && $respuesta->successful() => '[oculta: trae credenciales]',
                    default => Str::limit(mb_scrub($respuesta->body()), self::LARGO_LOG),
                },
                'error' => $respuesta === null ? 'Sin respuesta' : null,
            ]);
        }

        if (! $respuesta->successful() || (! $binario && $respuesta->json('estado') !== 'exito')) {
            throw $this->falla($respuesta);
        }

        return $respuesta;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function censurar(array $datos): array
    {
        foreach (self::SECRETOS as $campo) {
            if (isset($datos[$campo])) {
                $datos[$campo] = '***';
            }
        }

        return $datos;
    }

    /** Para los endpoints públicos: sin credenciales. */
    private function publica(string $baseUrl): ConexionFacturacion
    {
        return (new ConexionFacturacion)->forceFill(['base_url' => $baseUrl, 'api_key' => '', 'api_secret' => '']);
    }

    private function falla(Response $respuesta): FallaDeFacturacion
    {
        $estado = $respuesta->status();
        $mensaje = $respuesta->json('mensaje');
        $errores = $respuesta->json('errores');
        $errores = is_array($errores) ? $errores : [];
        $detalle = implode(' ', array_unique(array_filter([$mensaje, ...Arr::flatten($errores)], is_string(...))));
        $texto = $detalle !== ''
            ? 'La API de facturación respondió: '.Str::limit($detalle, 400)
            : "La API de facturación devolvió un error ({$estado}).";

        return match (true) {
            $estado === 401 => new FallaDeFacturacion('La API de facturación rechazó las credenciales.', TipoFalla::Acceso, http: $estado),
            $estado === 403 => new FallaDeFacturacion($detalle === '' ? 'La API de facturación rechazó las credenciales.' : $texto, TipoFalla::Acceso, http: $estado),
            $estado === 404 => new FallaDeFacturacion($texto, TipoFalla::NoExiste, http: $estado),
            $estado === 400, $estado === 422 => new FallaDeFacturacion($texto, TipoFalla::Datos, array_values(array_filter(array_keys($errores), is_string(...))), http: $estado),
            $estado === 429 => new FallaDeFacturacion($texto, TipoFalla::Limite, espera: min(3600, max(10, (int) $respuesta->header('Retry-After'))), http: $estado),
            // Un 2xx que no confirma el éxito tampoco permite saber qué pasó.
            $respuesta->successful(), $respuesta->serverError(), in_array($estado, [408, 409, 425], true) => new FallaDeFacturacion($texto, TipoFalla::Incierta, http: $estado),
            default => new FallaDeFacturacion($texto, http: $estado),
        };
    }
}
