<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;

/**
 * Las series numeran los comprobantes: el número lo pone este sistema, y la
 * API solo debe conocer la serie y en qué local se usa. Con comprobantes
 * emitidos, una serie solo se activa o desactiva.
 */
class GestionarSerie
{
    public function __construct(
        private readonly GuardarAuditado $guardar,
        private readonly Auditor $auditor,
        private readonly CuentaEnApi $cuenta,
        private readonly ApiSunatClient $api,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     * @return bool Si la API ya conoce la serie tal como quedó.
     */
    public function guardar(User $actor, Serie $serie, array $datos): bool
    {
        $nueva = ! $serie->exists;
        $usada = ! $nueva && $serie->comprobantes()->exists();
        $antes = $serie->replicate(['sincronizada_at']);

        if ($usada) {
            // Con comprobantes, el último número lo lleva la numeración: no se toca.
            $datos['ultimo_correlativo'] = $serie->ultimo_correlativo;
        }

        $serie->fill($datos);

        if ($usada && $serie->isDirty(['sucursal_id', 'tipo_comprobante', 'entorno', 'serie'])) {
            throw new ConfiguracionInvalida("La serie {$antes->serie} ya tiene comprobantes: solo puedes activarla o desactivarla.");
        }

        $otraSerie = $serie->isDirty(['tipo_comprobante', 'entorno', 'serie']);
        $cambiaEnApi = $serie->isDirty(['activa', 'ultimo_correlativo', 'sucursal_id']);
        $sincronizada = ! $nueva && $serie->sincronizada_at !== null;
        $serie->discardChanges();

        if ($sincronizada && $otraSerie) {
            // En la API es otra serie: la anterior se apaga allí y la nueva espera a sincronizarse.
            $this->enApi($serie, fn (ConexionFacturacion $conexion, int $id) => $this->api->actualizarSerie($conexion, $id, ['activo' => false]));
            $serie->sincronizada_at = null;
        } elseif ($sincronizada && $cambiaEnApi) {
            $sincronizada = $this->enApi($serie, function (ConexionFacturacion $conexion, int $id) use ($antes, $datos): void {
                $cambios = array_filter([
                    'activo' => (bool) $datos['activa'] !== $antes->activa ? (bool) $datos['activa'] : null,
                    // La API guarda el último número usado, igual que aquí.
                    'correlativo' => (int) $datos['ultimo_correlativo'] !== $antes->ultimo_correlativo ? (int) $datos['ultimo_correlativo'] : null,
                    'sucursal_id' => (int) $datos['sucursal_id'] !== $antes->sucursal_id ? $this->localEnApi($conexion, Sucursal::query()->whereKey($datos['sucursal_id'])->firstOrFail()) : null,
                ], fn ($valor): bool => $valor !== null);

                $this->api->actualizarSerie($conexion, $id, $cambios);
            });

            if (! $sincronizada) {
                $serie->sincronizada_at = null;
            }
        }

        $this->guardar->ejecutar($actor, $serie, $datos, $nueva ? AccionAuditada::SerieCreada : AccionAuditada::SerieActualizada, (string) $datos['serie']);

        return $serie->sincronizada_at !== null;
    }

    /** Solo sin comprobantes. En la API no se borra: se desactiva, y su número queda reservado. */
    public function eliminar(User $actor, Serie $serie): void
    {
        if ($serie->comprobantes()->exists()) {
            throw new ConfiguracionInvalida("La serie {$serie->serie} ya tiene comprobantes. Para conservarlos no se elimina: desactívala.");
        }

        if ($serie->sincronizada_at !== null) {
            $this->enApi($serie, fn (ConexionFacturacion $conexion, int $id) => $this->api->actualizarSerie($conexion, $id, ['activo' => false]));
        }

        DB::transaction(function () use ($actor, $serie): void {
            $this->auditor->registrar(AccionAuditada::SerieEliminada, $actor, $serie, $serie->serie, antes: $serie->only(['sucursal_id', 'tipo_comprobante', 'entorno', 'ultimo_correlativo']));
            $serie->delete();
        });
    }

    /**
     * Hace el cambio en la API si allí trabaja la serie: misma cuenta y mismo entorno.
     *
     * @param  callable(ConexionFacturacion, int): void  $cambio
     * @return bool Si se hizo.
     */
    private function enApi(Serie $serie, callable $cambio): bool
    {
        $empresa = $serie->sucursal->empresa;
        $conexion = $this->cuenta->verificada($empresa);

        if ($conexion === null || $conexion->entorno !== $serie->entorno) {
            return false;
        }

        $this->cuenta->datos($conexion, $empresa);

        foreach ($this->api->series($conexion) as $fila) {
            if (is_array($fila) && ($fila['tipo_documento'] ?? null) === $serie->tipo_comprobante->value && ($fila['serie'] ?? null) === $serie->serie && is_int($fila['id'] ?? null)) {
                $cambio($conexion, $fila['id']);

                return true;
            }
        }

        return false;
    }

    private function localEnApi(ConexionFacturacion $conexion, Sucursal $sucursal): int
    {
        foreach ($this->api->sucursales($conexion) as $local) {
            if (is_array($local) && ($local['cod_local'] ?? null) === $sucursal->cod_local && is_int($local['id'] ?? null)) {
                return $local['id'];
            }
        }

        $id = $this->api->crearSucursal($conexion, $sucursal)['id'] ?? null;

        return is_int($id) ? $id : throw new ConfiguracionInvalida("La API no confirmó la sucursal {$sucursal->nombre}.");
    }
}
