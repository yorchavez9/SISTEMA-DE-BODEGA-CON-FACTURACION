<?php

namespace App\Modules\Configuracion\Actions;

use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Documentos\Services\ApisPeruClient;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;

/** Una conexión solo queda verificada si el servicio respondió con datos del RUC propio. */
class ProbarConexiones
{
    public function __construct(
        private readonly ApiSunatClient $facturacion,
        private readonly ApisPeruClient $documentos,
    ) {}

    public function facturacion(): void
    {
        $conexion = ConexionFacturacion::actual() ?? throw new ConfiguracionInvalida('Primero guarda los datos de la conexión.');
        $ruc = $this->rucPropio();

        $conexion->forceFill(['verificada_at' => null])->save();
        $datos = $this->facturacion->empresa($conexion);

        if (($datos['ruc'] ?? null) !== $ruc) {
            throw new ConfiguracionInvalida('La API respondió, pero las credenciales no corresponden al RUC de tu empresa.');
        }

        if (isset($datos['entorno']) && $datos['entorno'] !== $conexion->entorno->value) {
            throw new ConfiguracionInvalida('La API respondió, pero está configurada en otro entorno. Revisa si es de pruebas o de producción.');
        }

        $conexion->forceFill(['verificada_at' => now(), 'pausada_at' => null, 'pausa_motivo' => null])->save();
    }

    public function documentos(): void
    {
        $conexion = ConexionDocumentos::actual() ?? throw new ConfiguracionInvalida('Primero guarda el token.');
        $ruc = $this->rucPropio();

        $conexion->forceFill(['verificada_at' => null])->save();
        $this->documentos->ruc($conexion, $ruc);
        $conexion->forceFill(['verificada_at' => now()])->save();
    }

    private function rucPropio(): string
    {
        return Empresa::actual()->ruc ?? throw new ConfiguracionInvalida('Primero registra el RUC de tu empresa.');
    }
}
