<?php

namespace App\Modules\Configuracion\Services;

use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;

/**
 * La cuenta de una empresa en la API de facturación. Antes de cambiar algo allí
 * se confirma que las credenciales siguen siendo del mismo RUC.
 */
class CuentaEnApi
{
    public function __construct(private readonly ApiSunatClient $api) {}

    /** La conexión verificada, o null si aún no hay una. */
    public function verificada(Empresa $empresa): ?ConexionFacturacion
    {
        $conexion = $empresa->conexion;

        return $conexion?->verificada_at === null ? null : $conexion;
    }

    /** La conexión verificada, o un error que dice qué falta. */
    public function exigir(Empresa $empresa): ConexionFacturacion
    {
        $conexion = $empresa->conexion;

        if ($conexion === null || $conexion->desconectada()) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} no está conectada a la API de facturación.");
        }

        return $conexion->verificada_at === null
            ? throw new ConfiguracionInvalida("Primero prueba la conexión de {$empresa->nombre()} con la API de facturación.")
            : $conexion;
    }

    /**
     * Los datos de la cuenta, tal como los tiene la API.
     *
     * @return array<string, mixed>
     */
    public function datos(ConexionFacturacion $conexion, Empresa $empresa): array
    {
        $datos = $this->api->empresa($conexion);

        if (($datos['ruc'] ?? null) !== $empresa->ruc) {
            throw new FallaDeFacturacion('Las credenciales de la API pertenecen a otro RUC. No se cambió nada.');
        }

        return $datos;
    }

    /**
     * Cambia la cuenta en la API: nada se guarda aquí si allí no se confirmó.
     *
     * @param  array<string, mixed>  $cambios
     */
    public function actualizar(Empresa $empresa, array $cambios): void
    {
        $conexion = $this->exigir($empresa);
        $this->datos($conexion, $empresa);
        $this->api->actualizarEmpresa($conexion, $cambios);
    }
}
