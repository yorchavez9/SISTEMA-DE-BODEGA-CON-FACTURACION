<?php

namespace App\Modules\Facturacion\Services;

use App\Models\User;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Actions\ReservarComprobante;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\EstadoTramite;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Enums\TramiteDevolucion;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarAnulacion;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Jobs\ProcesarResumen;
use App\Modules\Facturacion\Models\AnulacionElectronica;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Ventas\Models\Devolucion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Resúmenes diarios, anulaciones y notas de crédito. */
class Tramites
{
    /** SUNAT acepta resúmenes y anulaciones hasta esta cantidad de días después de emitir. */
    public const int DIAS_DE_PLAZO = 7;

    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly EmisorElectronico $emisor,
        private readonly Emision $emision,
        private readonly ReservarComprobante $reservar,
    ) {}

    /** Agrupa las boletas de ese día de una empresa que esperan resumen, sin importar la sucursal. */
    public function generarResumen(Empresa $empresa, CarbonImmutable $fecha, ?User $usuario = null): ResumenDiario
    {
        $conexion = $empresa->conexion;

        if (! $conexion?->puedeEnviar()) {
            throw new FallaDeFacturacion('La conexión de la empresa con la API de facturación no está lista. Revísala en Configuración, Empresas.');
        }

        if (ResumenDiario::query()->deConexion($conexion)->whereDate('fecha_resumen', $fecha)->whereIn('estado', [EstadoTramite::PorEnviar, EstadoTramite::Enviando])->exists()) {
            throw new FallaDeFacturacion('Ya se está enviando un resumen de ese día. Espera a que termine.');
        }

        if (! Comprobante::query()->esperanResumen()->deConexion($conexion)->whereDate('fecha_emision', $fecha)->exists()) {
            throw new FallaDeFacturacion('No hay boletas de ese día esperando un resumen.');
        }

        $resumen = ResumenDiario::create([
            'user_id' => $usuario?->id,
            'empresa_id' => $empresa->id,
            'entorno' => $conexion->entorno,
            'fecha_resumen' => $fecha,
            'clave' => (string) Str::uuid(),
            'estado' => EstadoTramite::PorEnviar,
            'proximo_intento_at' => now(),
        ]);
        ProcesarResumen::dispatch($resumen->id)->afterCommit();

        return $resumen;
    }

    public function resumen(int $id): void
    {
        $resumen = ResumenDiario::query()->find($id);
        $conexion = $resumen === null ? null : ConexionFacturacion::deEmpresa($resumen->empresa_id);

        if ($resumen === null || ! $conexion?->puedeEnviar() || $resumen->entorno !== $conexion->entorno) {
            return;
        }

        $porEnviar = $resumen->estado !== EstadoTramite::EnProceso;

        if (! $resumen->reclamar($porEnviar ? ['estado' => EstadoTramite::Enviando] : [])) {
            return;
        }

        try {
            $porEnviar
                ? $this->enviarResumen($conexion, $resumen)
                : $this->consultarResumen($resumen, $this->api->estadoResumen($conexion, (int) $resumen->api_id));
        } catch (FallaDeFacturacion $falla) {
            if ($falla->tipo === TipoFalla::Datos && $porEnviar) {
                $resumen->update(['estado' => EstadoTramite::Error, 'mensaje' => $falla->getMessage(), 'proximo_intento_at' => null]);
                // Quizá un intento anterior sí llegó: cada boleta dice en qué quedó.
                $this->consultarBoletas(Comprobante::query()->esperanResumen()->where('empresa_id', $resumen->empresa_id)->where('entorno', $resumen->entorno)->whereDate('fecha_emision', $resumen->fecha_resumen)->pluck('id')->all());
            } else {
                $this->posponer($conexion, $resumen, $falla);
            }
        }

        if ($resumen->proximo_intento_at !== null) {
            ProcesarResumen::dispatch($resumen->id)->delay($resumen->proximo_intento_at);
        }
    }

    /** Decide cómo informar una devolución, cuando SUNAT ya aceptó el comprobante de la venta. */
    public function devolucion(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $devolucion = Devolucion::query()->lockForUpdate()->find($id);

            if ($devolucion?->tramite !== TramiteDevolucion::Pendiente) {
                return;
            }

            $comprobante = $devolucion->venta->comprobante;

            if ($comprobante?->estado !== EstadoComprobante::Aceptado) {
                return;
            }

            $enPlazo = $comprobante->fecha_emision->gte(today()->subDays(self::DIAS_DE_PLAZO));

            if ($devolucion->total !== $comprobante->total || ! $enPlazo) {
                $this->nota($devolucion, $comprobante);

                return;
            }

            $anulacion = AnulacionElectronica::create([
                'comprobante_id' => $comprobante->id,
                'devolucion_id' => $devolucion->id,
                'motivo' => $devolucion->motivo,
                'clave' => (string) Str::uuid(),
                'estado' => EstadoTramite::PorEnviar,
                'proximo_intento_at' => now(),
            ]);
            $devolucion->update(['tramite' => TramiteDevolucion::Anulacion, 'tramite_mensaje' => null]);
            ProcesarAnulacion::dispatch($anulacion->id)->afterCommit();
        }, attempts: 3);
    }

    /** Emite la nota de una devolución cuya anulación no se logró. */
    public function notaTrasFallo(Devolucion $devolucion): void
    {
        DB::transaction(function () use ($devolucion): void {
            $devolucion = Devolucion::query()->lockForUpdate()->findOrFail($devolucion->id);
            $comprobante = $devolucion->venta->comprobante;

            if ($devolucion->tramite !== TramiteDevolucion::Fallido || $comprobante?->estado !== EstadoComprobante::Aceptado) {
                throw new FallaDeFacturacion('Esta devolución ya no necesita una nota de crédito.');
            }

            if (! $this->nota($devolucion, $comprobante)) {
                throw new FallaDeFacturacion((string) $devolucion->tramite_mensaje);
            }
        }, attempts: 3);
    }

    public function anulacion(int $id): void
    {
        $anulacion = AnulacionElectronica::query()->with(['comprobante', 'devolucion'])->find($id);
        $conexion = $anulacion === null ? null : ConexionFacturacion::deEmpresa($anulacion->comprobante->empresa_id);

        if ($anulacion === null || ! $conexion?->puedeEnviar() || $anulacion->comprobante->entorno !== $conexion->entorno) {
            return;
        }

        $porEnviar = $anulacion->estado !== EstadoTramite::EnProceso;

        if (! $anulacion->reclamar($porEnviar ? ['estado' => EstadoTramite::Enviando] : [])) {
            return;
        }

        try {
            $porEnviar ? $this->enviarAnulacion($conexion, $anulacion) : $this->consultarAnulacion($conexion, $anulacion);
        } catch (FallaDeFacturacion $falla) {
            $this->posponer($conexion, $anulacion, $falla);
        }

        if ($anulacion->proximo_intento_at !== null) {
            ProcesarAnulacion::dispatch($anulacion->id)->delay($anulacion->proximo_intento_at);
        }
    }

    private function enviarResumen(ConexionFacturacion $conexion, ResumenDiario $resumen): void
    {
        $datos = $this->api->crearResumen($conexion, $resumen);
        $this->exigirId($datos, 'id_resumen');
        $resumen->update([
            'api_id' => $datos['id_resumen'],
            'identificador' => is_string($datos['identifier'] ?? null) ? $datos['identifier'] : null,
            'estado' => EstadoTramite::EnProceso,
            'mensaje' => null,
            'intentos' => 0,
        ]);
        $resumen->update(['proximo_intento_at' => $resumen->consultaTras()]);

        $documentos = is_array($datos['documentos'] ?? null) ? $datos['documentos'] : [];
        $boletas = Comprobante::query()
            ->where('empresa_id', $resumen->empresa_id)
            ->where('entorno', $resumen->entorno)
            ->where('tipo', TipoComprobante::Boleta)
            ->whereIn('api_id', array_column($documentos, 'id'))
            ->get();

        foreach ($boletas as $boleta) {
            $boleta->pasarA(EstadoComprobante::Enviado, "Incluida en el resumen {$resumen->identificador}.", ['resumen_id' => $resumen->id, 'proximo_intento_at' => null]);
        }

        // Un resumen lleva hasta 500 boletas; las demás van en otro.
        if ((int) ($datos['restantes'] ?? 0) > 0) {
            $this->generarResumen($resumen->empresa, $resumen->fecha_resumen, $resumen->usuario);
        }
    }

    /** @param  array<string, mixed>  $datos */
    private function consultarResumen(ResumenDiario $resumen, array $datos): void
    {
        $estado = EstadoTramite::deApi($datos['estado_sunat'] ?? null);

        if ($estado === EstadoTramite::EnProceso) {
            $resumen->update(['proximo_intento_at' => $resumen->consultaTras()]);

            return;
        }

        $descripcion = $datos['descripcion_sunat'] ?? null;
        $resumen->update(['estado' => $estado, 'mensaje' => is_string($descripcion) ? $descripcion : null, 'proximo_intento_at' => null]);

        $documentos = is_array($datos['documentos'] ?? null) ? $datos['documentos'] : [];
        $estados = array_column($documentos, 'estado_sunat', 'id');
        $sinRespuesta = [];

        foreach ($resumen->comprobantes()->with('venta')->where('estado', EstadoComprobante::Enviado)->get() as $boleta) {
            $deBoleta = EstadoComprobante::deApi($estados[$boleta->api_id] ?? null);

            if (in_array($deBoleta, [EstadoComprobante::Aceptado, EstadoComprobante::Rechazado], true)) {
                $this->emisor->registrarEstado($boleta, $deBoleta, $datos['codigo_sunat'] ?? null, $descripcion);
            } else {
                $sinRespuesta[] = $boleta->id;
            }
        }

        $this->consultarBoletas($sinRespuesta);
    }

    /** @param  array<int, int>  $ids */
    private function consultarBoletas(array $ids): void
    {
        Comprobante::query()->whereKey($ids)->update(['proximo_intento_at' => now(), 'intentos' => 0]);

        foreach ($ids as $id) {
            ProcesarComprobante::dispatch($id);
        }
    }

    private function enviarAnulacion(ConexionFacturacion $conexion, AnulacionElectronica $anulacion): void
    {
        try {
            $datos = $this->api->anular($conexion, $anulacion);
            $this->exigirId($datos, $anulacion->comprobante->tipo === TipoComprobante::Boleta ? 'id_resumen' : 'id_anulacion');
        } catch (FallaDeFacturacion $falla) {
            if ($falla->tipo !== TipoFalla::Datos) {
                throw $falla;
            }

            // Si un intento anterior sí llegó, el comprobante ya figura en anulación.
            $estado = $this->estadoDelComprobante($conexion, $anulacion);

            if (! in_array($estado, [EstadoComprobante::Anulando, EstadoComprobante::Anulado], true)) {
                $this->terminarAnulacion($anulacion, EstadoTramite::Error, $falla->getMessage());

                return;
            }

            $datos = [];
        }

        $identificador = $datos['identifier'] ?? null;
        $anulacion->update([
            'api_id' => $datos['id_resumen'] ?? $datos['id_anulacion'] ?? null,
            'identificador' => is_string($identificador) ? $identificador : null,
            'estado' => EstadoTramite::EnProceso,
            'mensaje' => null,
            'intentos' => 0,
        ]);
        $anulacion->update(['proximo_intento_at' => $anulacion->consultaTras()]);
        $anulacion->comprobante->pasarA(EstadoComprobante::Anulando, $anulacion->motivo, ['proximo_intento_at' => null]);
    }

    private function consultarAnulacion(ConexionFacturacion $conexion, AnulacionElectronica $anulacion): void
    {
        $descripcion = null;

        if ($anulacion->api_id === null) {
            $estado = match ($this->estadoDelComprobante($conexion, $anulacion)) {
                EstadoComprobante::Anulado => EstadoTramite::Aceptado,
                EstadoComprobante::Aceptado => EstadoTramite::Rechazado,
                default => EstadoTramite::EnProceso,
            };
        } else {
            $datos = $anulacion->comprobante->tipo === TipoComprobante::Boleta
                ? $this->api->estadoResumen($conexion, $anulacion->api_id)
                : $this->api->estadoBaja($conexion, $anulacion->api_id);
            $estado = EstadoTramite::deApi($datos['estado_sunat'] ?? null);
            $descripcion = $datos['descripcion_sunat'] ?? null;
        }

        if ($estado === EstadoTramite::EnProceso) {
            $anulacion->update(['proximo_intento_at' => $anulacion->consultaTras()]);

            return;
        }

        $this->terminarAnulacion($anulacion, $estado, is_string($descripcion) ? $descripcion : null);
    }

    private function terminarAnulacion(AnulacionElectronica $anulacion, EstadoTramite $estado, ?string $mensaje): void
    {
        DB::transaction(function () use ($anulacion, $estado, $mensaje): void {
            $anulacion->update(['estado' => $estado, 'mensaje' => $mensaje, 'proximo_intento_at' => null]);

            if ($estado === EstadoTramite::Aceptado) {
                $anulacion->comprobante->pasarA(EstadoComprobante::Anulado, $mensaje, ['proximo_intento_at' => null]);

                return;
            }

            // La venta sigue declarada: hace falta una nota de crédito.
            $anulacion->comprobante->pasarA(EstadoComprobante::Aceptado, 'No se pudo anular. '.$mensaje, ['proximo_intento_at' => null]);
            $anulacion->devolucion->update([
                'tramite' => TramiteDevolucion::Fallido,
                'tramite_mensaje' => Str::limit($mensaje ?? 'SUNAT no aceptó la anulación.', 490),
            ]);
        });
    }

    private function estadoDelComprobante(ConexionFacturacion $conexion, AnulacionElectronica $anulacion): EstadoComprobante
    {
        return EstadoComprobante::deApi(data_get($this->api->documento($conexion, $anulacion->comprobante), 'sunat.estado'));
    }

    /** Falso si la sucursal no tiene una serie para la nota: queda pendiente y con el motivo. */
    private function nota(Devolucion $devolucion, Comprobante $comprobante): bool
    {
        $letra = $comprobante->serie[0];
        $serie = $this->emision->serie($comprobante->sucursal, TipoComprobante::NotaCredito, $letra);

        if ($serie === null) {
            $devolucion->update(['tramite_mensaje' => "Falta una serie de nota de crédito que empiece con {$letra} en {$comprobante->sucursal->nombre}."]);

            return false;
        }

        $this->reservar->nota($devolucion, $comprobante, $serie);
        $devolucion->update(['tramite' => TramiteDevolucion::Nota, 'tramite_mensaje' => null]);

        return true;
    }

    /** @param  array<string, mixed>  $datos */
    private function exigirId(array $datos, string $campo): void
    {
        if (! is_int($datos[$campo] ?? null)) {
            throw new FallaDeFacturacion('La API de facturación dio una respuesta que no se entiende.', TipoFalla::Incierta);
        }
    }

    private function posponer(ConexionFacturacion $conexion, ResumenDiario|AnulacionElectronica $tramite, FallaDeFacturacion $falla): void
    {
        if ($falla->tipo === TipoFalla::Acceso) {
            $conexion->pausar($falla->getMessage());
        }

        $tramite->update([
            'mensaje' => $falla->getMessage(),
            'proximo_intento_at' => $falla->espera === null ? $tramite->reintentoTras() : now()->addSeconds($falla->espera),
        ]);
    }
}
