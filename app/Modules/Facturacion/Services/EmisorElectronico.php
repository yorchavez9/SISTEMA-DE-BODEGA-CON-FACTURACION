<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Jobs\TramitarDevolucion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Support\Dinero;
use Illuminate\Support\Facades\Storage;

/**
 * Lleva cada comprobante desde su reserva hasta la respuesta de SUNAT, un paso
 * por llamada. Ante la duda se consulta: nunca se reenvía a ciegas.
 */
class EmisorElectronico
{
    /** Consultas tras las que un envío sin respuesta de SUNAT se vuelve a pedir. */
    private const int CONSULTAS_ANTES_DE_REENVIAR = 4;

    /** Después se descargan solo si alguien los pide. */
    private const int INTENTOS_DE_DESCARGA = 6;

    public function __construct(private readonly ApiSunatClient $api) {}

    public function procesar(int $id): void
    {
        $comprobante = Comprobante::query()->find($id);
        $conexion = $comprobante === null ? null : ConexionFacturacion::deEmpresa($comprobante->empresa_id);

        if ($comprobante === null || ! $conexion?->puedeEnviar() || $comprobante->entorno !== $conexion->entorno) {
            return;
        }

        $antes = $comprobante->estado;

        if (! $comprobante->reclamar($antes === EstadoComprobante::PorEmitir ? ['estado' => EstadoComprobante::Emitiendo] : [])) {
            return;
        }

        try {
            match ($antes) {
                EstadoComprobante::PorEmitir => $this->aplicar($comprobante, $this->api->crear($conexion, $comprobante)),
                EstadoComprobante::Emitiendo, EstadoComprobante::Incierto => $this->aclarar($conexion, $comprobante),
                EstadoComprobante::Aceptado => $this->descargar($conexion, $comprobante),
                default => $this->consultar($conexion, $comprobante),
            };
        } catch (FallaDeFacturacion $falla) {
            $this->fallar($conexion, $comprobante, $falla);
        }
    }

    /** @param  array<string, mixed>  $datos  Comprobante tal como lo devuelve la API. */
    public function aplicar(Comprobante $comprobante, array $datos): void
    {
        $id = $datos['id'] ?? null;

        if (! is_int($id) || ($datos['serie'] ?? null) !== $comprobante->serie || (int) ($datos['correlativo'] ?? 0) !== $comprobante->correlativo) {
            throw new FallaDeFacturacion('La API de facturación dio una respuesta que no se entiende.', TipoFalla::Incierta);
        }

        $sunat = is_array($datos['sunat'] ?? null) ? $datos['sunat'] : [];
        $total = $datos['totales']['total'] ?? null;
        $notas = is_array($sunat['notas'] ?? null) ? array_values(array_filter($sunat['notas'], fn (mixed $nota): bool => is_string($nota) && trim($nota) !== '')) : [];
        $archivos = is_array($datos['archivos'] ?? null) ? $datos['archivos'] : null;

        $this->registrarEstado($comprobante, EstadoComprobante::deApi($sunat['estado'] ?? null), $sunat['codigo'] ?? null, $sunat['descripcion'] ?? null, [
            'api_id' => $id,
            'total_api' => is_numeric($total) ? (string) Dinero::redondear((string) $total) : $comprobante->total_api,
            'observaciones' => $notas === [] ? null : $notas,
            // La API da la dirección de cada archivo solo cuando lo tiene.
            'archivos' => $archivos === null ? $comprobante->archivos : ['xml' => filled($archivos['xml'] ?? null), 'cdr' => filled($archivos['cdr'] ?? null)],
        ]);
    }

    /** @param  array<string, mixed>  $cambios */
    public function registrarEstado(Comprobante $comprobante, EstadoComprobante $estado, mixed $codigo, mixed $descripcion, array $cambios = []): void
    {
        $nuevo = $estado !== $comprobante->estado;
        $comprobante->fill([...$cambios, 'intentos' => $nuevo ? 0 : $comprobante->intentos]);
        $enResumen = $comprobante->modo_envio === ModoEnvioBoletas::Resumen;

        if ($estado === EstadoComprobante::Pendiente && $enResumen) {
            if ($comprobante->resumen?->enCurso() === true) {
                // La API la mantiene pendiente hasta que SUNAT responde al resumen.
                $comprobante->proximo_intento_at = null;
                $comprobante->save();

                return;
            }

            // Fuera de cualquier resumen: la tomará el siguiente.
            $comprobante->resumen_id = null;
        }

        $proximo = match ($estado) {
            EstadoComprobante::Pendiente => $enResumen ? null : $comprobante->consultaTras(),
            EstadoComprobante::Enviado => $comprobante->consultaTras(),
            EstadoComprobante::Aceptado => $enResumen ? null : now(),
            // La anulación en curso se sigue por su propio trámite.
            default => null,
        };

        $comprobante->pasarA($estado, is_string($descripcion) ? $descripcion : null, [
            'codigo_sunat' => is_scalar($codigo) ? mb_substr((string) $codigo, 0, 30) : null,
            'proximo_intento_at' => $proximo,
            'aceptado_at' => $estado === EstadoComprobante::Aceptado ? ($comprobante->aceptado_at ?? now()) : $comprobante->aceptado_at,
        ]);

        if ($proximo !== null) {
            ProcesarComprobante::dispatch($comprobante->id)->delay($proximo);
        }

        if ($nuevo && $estado === EstadoComprobante::Aceptado) {
            foreach ($comprobante->venta->devoluciones()->where('tramite', 'pendiente')->pluck('id') as $devolucion) {
                TramitarDevolucion::dispatch((int) $devolucion);
            }
        }
    }

    /** Trae un archivo de la API y conserva XML y CDR en el disco privado. */
    public function archivo(Comprobante $comprobante, string $tipo): string
    {
        $columna = $tipo === 'xml' ? 'xml_path' : 'cdr_path';
        $guardado = $comprobante->getAttribute($columna);

        if (is_string($guardado) && Storage::disk('local')->exists($guardado)) {
            return $guardado;
        }

        $conexion = ConexionFacturacion::deEmpresa($comprobante->empresa_id);

        if ($comprobante->api_id === null || $conexion?->verificada_at === null || $conexion->entorno !== $comprobante->entorno) {
            throw new FallaDeFacturacion('Este archivo todavía no está disponible.');
        }

        $contenido = $this->api->archivo($conexion, $comprobante, $tipo === 'xml' ? 'xml' : 'cdr');
        $ruta = implode('/', [
            'comprobantes', "empresa-{$comprobante->empresa_id}", $comprobante->entorno->value, $comprobante->fecha_emision->format('Y/m'),
            "{$comprobante->tipo->value}-{$comprobante->serie}-{$comprobante->correlativo}.".($tipo === 'xml' ? 'xml' : 'zip'),
        ]);

        if (! Storage::disk('local')->put($ruta, $contenido)) {
            throw new FallaDeFacturacion('No se pudo guardar el archivo. Revisa el espacio en disco.');
        }

        // El XML puede cambiar hasta que SUNAT lo acepta.
        if ($comprobante->estado === EstadoComprobante::Aceptado) {
            $comprobante->update([$columna => $ruta]);
        }

        return $ruta;
    }

    private function aclarar(ConexionFacturacion $conexion, Comprobante $comprobante): void
    {
        if ($comprobante->api_id !== null) {
            $this->aplicar($comprobante, $this->api->documento($conexion, $comprobante));

            return;
        }

        $encontrado = $this->api->buscar($conexion, $comprobante);

        if ($encontrado === null) {
            // Mismo número, misma clave y mismo cuerpo: si aquel envío llegó, la API repite su respuesta.
            $this->aplicar($comprobante, $this->api->crear($conexion, $comprobante));
        } elseif ($this->esElMismo($comprobante, $encontrado)) {
            $this->aplicar($comprobante, $encontrado);
        } else {
            $comprobante->pasarA(
                EstadoComprobante::ErrorDatos,
                "El número {$comprobante->numero()} ya existe en la API con otros datos. Revisa si la serie se usa en otro sistema.",
                ['proximo_intento_at' => null],
            );
        }
    }

    /** @param  array<string, mixed>  $datos */
    private function esElMismo(Comprobante $comprobante, array $datos): bool
    {
        $total = $datos['totales']['total'] ?? null;

        return is_numeric($total)
            && Dinero::redondear((string) $total)->esIgualA(Dinero::de($comprobante->total))
            && ($datos['cliente']['num_doc'] ?? null) === ($comprobante->payload['cliente']['num_doc'] ?? null)
            && str_starts_with((string) ($datos['fecha_emision'] ?? ''), $comprobante->fecha_emision->toDateString());
    }

    private function consultar(ConexionFacturacion $conexion, Comprobante $comprobante): void
    {
        $this->aplicar($comprobante, $this->api->documento($conexion, $comprobante));

        // La API lo tiene, pero SUNAT no respondió: se le pide que lo envíe otra vez.
        if ($comprobante->estado === EstadoComprobante::Pendiente
            && $comprobante->modo_envio !== ModoEnvioBoletas::Resumen
            && $comprobante->intentos >= self::CONSULTAS_ANTES_DE_REENVIAR) {
            $this->api->enviarDocumento($conexion, $comprobante);
        }
    }

    private function descargar(ConexionFacturacion $conexion, Comprobante $comprobante): void
    {
        foreach (['xml', 'cdr'] as $tipo) {
            $this->archivo($comprobante, $tipo);
        }

        $comprobante->update(['proximo_intento_at' => null, 'intentos' => 0]);
    }

    private function fallar(ConexionFacturacion $conexion, Comprobante $comprobante, FallaDeFacturacion $falla): void
    {
        $estado = $comprobante->estado;
        $enviando = $estado === EstadoComprobante::Emitiendo;
        $mensaje = $falla->getMessage();

        // Ya tiene respuesta de SUNAT: un fallo al consultar o descargar no la cambia.
        if (! in_array($estado, EstadoComprobante::sinRegistrar(), true)) {
            if ($falla->tipo === TipoFalla::Acceso) {
                $conexion->pausar($mensaje);
            }

            $abandona = $estado === EstadoComprobante::Aceptado && $comprobante->intentos >= self::INTENTOS_DE_DESCARGA;
            $comprobante->update(['proximo_intento_at' => $abandona ? null : $comprobante->reintentoTras()]);

            return;
        }

        if ($falla->tipo === TipoFalla::Acceso) {
            // La API lo rechazó antes de leerlo: el envío no cuenta y sigue en cuanto se restablezca el acceso.
            $conexion->pausar($mensaje);
            $comprobante->pasarA($enviando ? EstadoComprobante::PorEmitir : $estado, $mensaje, ['proximo_intento_at' => now(), 'intentos' => 0]);
        } elseif ($falla->tipo === TipoFalla::Limite) {
            $comprobante->pasarA($enviando ? EstadoComprobante::PorEmitir : $estado, $mensaje, [
                'proximo_intento_at' => now()->addSeconds($falla->espera ?? 60),
                'intentos' => $comprobante->intentos - 1,
            ]);
        } elseif ($falla->tipo === TipoFalla::Datos && in_array('correlativo', $falla->campos, true) && $enviando) {
            // El número ya existe allí: puede ser este mismo comprobante, así que se comprueba.
            $comprobante->pasarA(EstadoComprobante::Incierto, $mensaje, ['proximo_intento_at' => now()]);
        } elseif ($falla->tipo === TipoFalla::Datos) {
            $comprobante->pasarA(EstadoComprobante::ErrorDatos, $mensaje, ['proximo_intento_at' => null]);
        } else {
            $comprobante->pasarA(EstadoComprobante::Incierto, $mensaje, ['proximo_intento_at' => $comprobante->reintentoTras()]);
        }

        if ($comprobante->proximo_intento_at !== null && $falla->tipo !== TipoFalla::Acceso) {
            ProcesarComprobante::dispatch($comprobante->id)->delay($comprobante->proximo_intento_at);
        }
    }
}
