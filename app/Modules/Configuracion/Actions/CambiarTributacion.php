<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Brick\Math\BigDecimal;

/**
 * La API calcula los comprobantes con su propio régimen e IGV, así que primero
 * se cambia allí y solo si lo confirma cambia aquí. Sin una conexión verificada
 * se guarda como pendiente de sincronizar.
 */
class CambiarTributacion
{
    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly GuardarAuditado $guardar,
        private readonly CuentaEnApi $cuenta,
    ) {}

    public function ejecutar(User $actor, Empresa $empresa, Regimen $regimen, ?int $categoriaNrus, string $igvTasa): bool
    {
        if (Comprobante::haySinRegistrar($empresa->id)) {
            throw new ConfiguracionInvalida('Hay comprobantes sin enviar con el régimen actual. Resuélvelos en Comprobantes antes de cambiarlo.');
        }

        if ($regimen === Regimen::NuevoRus) {
            $igvTasa = '0.00';
        } else {
            $categoriaNrus = null;
        }

        $conexion = $this->cuenta->verificada($empresa);
        $sincroniza = $conexion !== null;

        if ($conexion !== null) {
            // Desde aquí la API puede haber cambiado aunque algo falle después.
            $empresa->forceFill(['sincronizada_at' => null])->save();
            $this->sincronizar($conexion, $empresa, $regimen, $categoriaNrus, $igvTasa);
        }

        $empresa->sincronizada_at = $sincroniza ? now()->toImmutable() : null;

        $this->guardar->ejecutar($actor, $empresa, [
            'regimen' => $regimen,
            'nrus_categoria' => $categoriaNrus,
            'igv_tasa' => $igvTasa,
        ], AccionAuditada::TributacionActualizada, 'Régimen e IGV');

        return $sincroniza;
    }

    /** Lleva a la API el régimen y el IGV que la empresa tiene aquí. */
    public function sincronizarGuardado(Empresa $empresa): void
    {
        if ($empresa->regimen === null) {
            return;
        }

        $this->sincronizar($this->cuenta->exigir($empresa), $empresa, $empresa->regimen, $empresa->nrus_categoria, $empresa->igv_tasa);
        $empresa->forceFill(['sincronizada_at' => now()])->save();
    }

    private function sincronizar(ConexionFacturacion $conexion, Empresa $empresa, Regimen $regimen, ?int $categoria, string $igvTasa): void
    {
        $this->cuenta->datos($conexion, $empresa);

        $this->api->actualizarEmpresa($conexion, array_filter([
            'tax_regime' => $regimen->value,
            'nrus_categoria' => $categoria === null ? null : (string) $categoria,
        ]));

        // La tasa solo se fuerza si el régimen no la trae ya: no consta cómo retirarla.
        if (! $this->coincide($conexion, $regimen, $igvTasa)) {
            $this->api->actualizarEmpresa($conexion, ['igv_rate_override' => (float) $igvTasa]);

            if (! $this->coincide($conexion, $regimen, $igvTasa)) {
                throw new FallaDeFacturacion('La API no confirmó el nuevo régimen e IGV. Aquí se conservan los anteriores; vuelve a intentarlo.');
            }
        }
    }

    private function coincide(ConexionFacturacion $conexion, Regimen $regimen, string $igvTasa): bool
    {
        $datos = $this->api->empresa($conexion);
        $tasa = $datos['tasa_igv_vigente'] ?? null;

        return ($datos['tax_regime'] ?? null) === $regimen->value
            && is_numeric($tasa)
            && BigDecimal::of((string) $tasa)->isEqualTo($igvTasa);
    }
}
