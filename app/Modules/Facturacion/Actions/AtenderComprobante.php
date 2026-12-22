<?php

namespace App\Modules\Facturacion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Lo que una persona puede hacer con un comprobante que no avanza solo. */
class AtenderComprobante
{
    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly Auditor $auditor,
    ) {}

    /** @param  array<string, string>  $cliente  Datos del cliente, corregidos o no. */
    public function reintentar(User $usuario, Comprobante $comprobante, array $cliente): void
    {
        $antes = $comprobante->payload['cliente'];

        if ($comprobante->estado === EstadoComprobante::ErrorDatos) {
            DB::transaction(function () use ($usuario, $comprobante, $cliente): void {
                $this->tomar($comprobante, EstadoComprobante::ErrorDatos);
                // Se busca el número antes de enviarlo. La clave cambia porque el cuerpo puede ser otro.
                $comprobante->pasarA(EstadoComprobante::Incierto, 'Se vuelve a intentar.', [
                    'payload' => [...$comprobante->payload, 'cliente' => $cliente],
                    'clave' => (string) Str::uuid(),
                    'intentos' => 0,
                    'proximo_intento_at' => now(),
                ], $usuario);
            });
            ProcesarComprobante::dispatch($comprobante->id);
        } elseif ($comprobante->estado === EstadoComprobante::Rechazado) {
            $this->pedir(
                $usuario,
                $comprobante,
                'Corregido y reenviado a SUNAT.',
                fn (ConexionFacturacion $conexion) => $this->api->corregirCliente($conexion, $comprobante, $cliente),
                ['payload' => [...$comprobante->payload, 'cliente' => $cliente], 'resumen_id' => null],
            );
        } else {
            throw new FallaDeFacturacion('Este comprobante no necesita correcciones.');
        }

        $this->auditor->registrarCambios(AccionAuditada::ComprobanteReintentado, $usuario, $comprobante, $comprobante->nombre(), $antes, $cliente);
    }

    /** Envía una boleta por separado en lugar de esperar el resumen diario. */
    public function enviarAhora(User $usuario, Comprobante $comprobante): void
    {
        if (! $comprobante->esperaResumen()) {
            throw new FallaDeFacturacion("{$comprobante->nombre()} no está esperando un resumen.");
        }

        $this->pedir(
            $usuario,
            $comprobante,
            'Enviada por separado, sin esperar el resumen.',
            fn (ConexionFacturacion $conexion) => $this->api->enviarDocumento($conexion, $comprobante),
        );
        $this->auditor->registrar(AccionAuditada::ComprobanteEnviado, $usuario, $comprobante, $comprobante->nombre());
    }

    /** Adelanta la próxima consulta o envío. */
    public function adelantar(Comprobante $comprobante): void
    {
        if (! in_array($comprobante->estado, EstadoComprobante::enProceso(), true) || $comprobante->estado === EstadoComprobante::Emitiendo) {
            throw new FallaDeFacturacion('Este comprobante no tiene nada por consultar.');
        }

        $comprobante->update(['proximo_intento_at' => now()]);
        ProcesarComprobante::dispatch($comprobante->id);
    }

    /**
     * @param  Closure(ConexionFacturacion): void  $peticion
     * @param  array<string, mixed>  $cambios
     */
    private function pedir(User $usuario, Comprobante $comprobante, string $mensaje, Closure $peticion, array $cambios = []): void
    {
        $conexion = ConexionFacturacion::deEmpresa($comprobante->empresa_id);
        $anterior = $comprobante->estado;

        if (! $conexion?->puedeEnviar() || $conexion->entorno !== $comprobante->entorno) {
            throw new FallaDeFacturacion('La conexión de la empresa con la API de facturación no está lista. Revísala en Configuración, Empresas.');
        }

        // Mientras dura la petición queda por verificar: si algo se corta, el sistema consulta en qué quedó.
        DB::transaction(function () use ($comprobante, $anterior): void {
            $this->tomar($comprobante, $anterior);
            $comprobante->update(['estado' => EstadoComprobante::Incierto, 'intentos' => 0, 'proximo_intento_at' => now()->addMinutes(2)]);
        });

        try {
            $peticion($conexion);
        } catch (FallaDeFacturacion $falla) {
            if ($falla->tipo !== TipoFalla::Incierta) {
                $comprobante->update(['estado' => $anterior, 'proximo_intento_at' => null]);

                throw $falla;
            }

            $mensaje = 'La API no respondió. Se está verificando si recibió el envío.';
        }

        $comprobante->pasarA(EstadoComprobante::Enviado, $mensaje, [
            ...$cambios,
            'modo_envio' => $comprobante->modo_envio === null ? null : ModoEnvioBoletas::Individual,
            'proximo_intento_at' => $comprobante->consultaTras(),
        ], $usuario);
        ProcesarComprobante::dispatch($comprobante->id)->delay($comprobante->proximo_intento_at);
    }

    /** Relee el comprobante con bloqueo: dos personas no pueden atenderlo a la vez. */
    private function tomar(Comprobante $comprobante, EstadoComprobante $esperado): void
    {
        $actual = Comprobante::query()->lockForUpdate()->findOrFail($comprobante->id);

        if ($actual->estado !== $esperado) {
            throw new FallaDeFacturacion('El comprobante cambió mientras lo revisabas. Actualiza la página.');
        }
    }
}
