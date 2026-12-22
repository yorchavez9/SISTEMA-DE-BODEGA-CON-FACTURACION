<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;

/**
 * Lleva una guía hasta la respuesta de SUNAT: la crea en la API (con su clave,
 * así repetir no la duplica) y después consulta su estado. Solo queda
 * «aceptada» si la API lo informa.
 */
final class SeguirGuia
{
    /** Minutos de espera según los intentos ya hechos. */
    private const array ESPERAS = [1, 2, 5, 10, 30, 60];

    public function __construct(private readonly ApiSunatClient $api) {}

    public function procesar(int $id): void
    {
        $guia = GuiaRemision::query()->find($id);
        $conexion = $guia === null ? null : ConexionFacturacion::deEmpresa($guia->empresa_id);

        if ($guia === null || ! $guia->estado->enProceso() || ! $conexion?->puedeEnviar() || $conexion->entorno !== $guia->entorno || ! $this->reclamar($guia)) {
            return;
        }

        try {
            if ($guia->estado === EstadoGuia::PorEmitir) {
                $this->aplicar($guia, $this->api->crearGuia($conexion, $guia));
            } else {
                $this->consultar($conexion, $guia);
            }
        } catch (FallaDeFacturacion $falla) {
            $this->fallar($guia, $falla);
        }
    }

    /** @param  array<string, mixed>  $datos  La guía como la devuelve la API. */
    public function aplicar(GuiaRemision $guia, array $datos): void
    {
        $id = $datos['id'] ?? null;

        if (! is_int($id) || ($datos['serie'] ?? null) !== $guia->serie || (int) ($datos['correlativo'] ?? 0) !== $guia->correlativo) {
            throw new FallaDeFacturacion('La API de facturación dio una respuesta que no se entiende.', TipoFalla::Incierta);
        }

        $sunat = is_array($datos['sunat'] ?? null) ? $datos['sunat'] : [];
        $codigo = is_scalar($sunat['codigo'] ?? null) ? mb_substr((string) $sunat['codigo'], 0, 30) : null;
        $descripcion = is_string($sunat['descripcion'] ?? null) ? $sunat['descripcion'] : null;

        $estado = match ($sunat['estado'] ?? null) {
            'aceptado' => EstadoGuia::Aceptada,
            // Con código «API» es un error de la propia API (token de SUNAT): ella lo reintenta al consultar.
            'rechazado' => $codigo === 'API' ? EstadoGuia::Enviada : EstadoGuia::Rechazada,
            default => EstadoGuia::Enviada,
        };

        $this->registrar($guia, $estado, $descripcion, ['api_id' => $id, 'codigo_sunat' => $codigo]);
    }

    private function consultar(ConexionFacturacion $conexion, GuiaRemision $guia): void
    {
        if ($guia->api_id === null) {
            // Se sabe que se envió, no con qué número interno: repetir con la clave lo dice.
            $this->aplicar($guia, $this->api->crearGuia($conexion, $guia));

            return;
        }

        try {
            $datos = $this->api->estadoGuia($conexion, $guia->api_id);
        } catch (FallaDeFacturacion $falla) {
            if ($falla->http !== 409) {
                throw $falla;
            }

            // El envío inicial falló antes de recibir el ticket de SUNAT: se repite.
            $this->api->reenviarGuia($conexion, $guia->api_id);
            $this->registrar($guia, EstadoGuia::Enviada, 'Se volvió a enviar a SUNAT.');

            return;
        }

        if ($datos === null) {
            $this->registrar($guia, EstadoGuia::Enviada, 'La API todavía no la envía a SUNAT.');

            return;
        }

        $this->aplicar($guia, $datos);
    }

    private function fallar(GuiaRemision $guia, FallaDeFacturacion $falla): void
    {
        // Datos que la API no admite: no se creó nada; repetir igual no sirve.
        if ($falla->tipo === TipoFalla::Datos && $guia->estado === EstadoGuia::PorEmitir) {
            $this->registrar($guia, EstadoGuia::ErrorDatos, $falla->getMessage());

            return;
        }

        $guia->update([
            'mensaje' => $falla->getMessage(),
            'intentos' => $guia->intentos + 1,
            'proximo_intento_at' => $falla->espera !== null ? now()->addSeconds($falla->espera) : $this->siguiente($guia->intentos + 1),
        ]);
    }

    /** @param  array<string, mixed>  $cambios */
    private function registrar(GuiaRemision $guia, EstadoGuia $estado, ?string $mensaje, array $cambios = []): void
    {
        $intentos = $estado === $guia->estado ? $guia->intentos + 1 : 0;

        $guia->update([
            ...$cambios,
            'estado' => $estado,
            'mensaje' => $mensaje,
            'intentos' => $intentos,
            'proximo_intento_at' => $estado->enProceso() ? $this->siguiente($intentos) : null,
            'aceptada_at' => $estado === EstadoGuia::Aceptada ? ($guia->aceptada_at ?? now()) : $guia->aceptada_at,
        ]);

        if ($estado->enProceso()) {
            ProcesarGuia::dispatch($guia->id)->delay($guia->proximo_intento_at);
        }
    }

    private function siguiente(int $intentos): \DateTimeInterface
    {
        return now()->addMinutes(self::ESPERAS[min($intentos, count(self::ESPERAS) - 1)]);
    }

    /**
     * Toma el paso: si otro proceso ya lo tiene, no se repite. Si se corta, la
     * guía vuelve a estar disponible en unos minutos.
     */
    private function reclamar(GuiaRemision $guia): bool
    {
        $tomada = GuiaRemision::query()
            ->whereKey($guia->id)
            ->where('estado', $guia->estado)
            ->where(fn ($consulta) => $consulta->whereNull('proximo_intento_at')->orWhere('proximo_intento_at', '<=', now()))
            ->update(['proximo_intento_at' => now()->addMinutes(3)]);

        return $tomada === 1;
    }
}
