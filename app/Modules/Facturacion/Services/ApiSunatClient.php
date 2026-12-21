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
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Rules\UrlDeApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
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

    /** @return array<string, mixed> */
    public function empresa(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/empresa');
    }

    /** @param  array<string, mixed>  $datos */
    public function actualizarEmpresa(ConexionFacturacion $conexion, array $datos): void
    {
        $this->enviar($conexion, 'PUT', '/empresa', $datos);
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

    /** @return array<array-key, mixed> */
    public function series(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/series');
    }

    public function crearSerie(ConexionFacturacion $conexion, Serie $serie, int $sucursalApi): void
    {
        $this->enviar($conexion, 'POST', '/series', ['series' => [[
            'tipo' => match ($serie->tipo_comprobante) {
                TipoComprobante::Factura => 'factura',
                TipoComprobante::Boleta => 'boleta',
                TipoComprobante::NotaCredito => 'nota_credito',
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
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  string|null  $clave  Con la misma clave y el mismo cuerpo, la API repite su respuesta.
     * @return array<string, mixed> El contenido de `datos` en la respuesta.
     */
    private function enviar(ConexionFacturacion $conexion, string $metodo, string $ruta, array $datos = [], ?Comprobante $comprobante = null, ?string $clave = null): array
    {
        $contenido = $this->pedir($conexion, $metodo, $ruta, $datos, $comprobante, $clave)->json('datos');

        return is_array($contenido) ? $contenido : [];
    }

    /** @param  array<string, mixed>  $datos */
    private function pedir(ConexionFacturacion $conexion, string $metodo, string $ruta, array $datos = [], ?Comprobante $comprobante = null, ?string $clave = null, bool $binario = false): Response
    {
        if (! UrlDeApi::esSegura($conexion->base_url)) {
            throw new FallaDeFacturacion('La dirección de la API de facturación no es válida.');
        }

        $inicio = hrtime(true);
        $respuesta = null;

        try {
            $respuesta = Http::baseUrl($conexion->base_url)
                ->withHeaders(array_filter(['X-Api-Key' => $conexion->api_key, 'X-Api-Secret' => $conexion->api_secret, 'Idempotency-Key' => $clave]))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(30)
                ->withoutRedirecting()
                ->send($metodo, $ruta, $datos === [] ? [] : ['json' => $datos]);
        } catch (ConnectionException) {
            throw new FallaDeFacturacion('La API de facturación no respondió. Revisa la dirección o vuelve a intentarlo.', TipoFalla::Incierta);
        } finally {
            ApiLog::query()->create([
                'comprobante_id' => $comprobante?->id,
                'metodo' => $metodo,
                'ruta' => $ruta,
                'http_status' => $respuesta?->status(),
                'duracion_ms' => intdiv(hrtime(true) - $inicio, 1_000_000),
                'solicitud' => $datos === [] ? null : Str::limit((string) json_encode($datos, JSON_UNESCAPED_UNICODE), self::LARGO_LOG),
                'respuesta' => $respuesta === null || ($binario && $respuesta->successful()) ? null : Str::limit(mb_scrub($respuesta->body()), self::LARGO_LOG),
                'error' => $respuesta === null ? 'Sin respuesta' : null,
            ]);
        }

        if (! $respuesta->successful() || (! $binario && $respuesta->json('estado') !== 'exito')) {
            throw $this->falla($respuesta);
        }

        return $respuesta;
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
            $estado === 401 => new FallaDeFacturacion('La API de facturación rechazó las credenciales.', TipoFalla::Acceso),
            $estado === 403 => new FallaDeFacturacion($detalle === '' ? 'La API de facturación rechazó las credenciales.' : $texto, TipoFalla::Acceso),
            $estado === 404 => new FallaDeFacturacion($texto, TipoFalla::NoExiste),
            $estado === 400, $estado === 422 => new FallaDeFacturacion($texto, TipoFalla::Datos, array_values(array_filter(array_keys($errores), is_string(...)))),
            $estado === 429 => new FallaDeFacturacion($texto, TipoFalla::Limite, espera: min(3600, max(10, (int) $respuesta->header('Retry-After')))),
            // Un 2xx que no confirma el éxito tampoco permite saber qué pasó.
            $respuesta->successful(), $respuesta->serverError(), in_array($estado, [408, 409, 425], true) => new FallaDeFacturacion($texto, TipoFalla::Incierta),
            default => new FallaDeFacturacion($texto),
        };
    }
}
