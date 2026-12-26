<?php

namespace App\Modules\Configuracion\Actions;

use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Documentos\Services\ApisPeruClient;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Services\ApiSunatClient;

/** Una conexión solo queda verificada si el servicio respondió con datos del RUC propio. */
class ProbarConexiones
{
    public function __construct(
        private readonly ApiSunatClient $facturacion,
        private readonly ApisPeruClient $documentos,
    ) {}

    /** @param  bool  $tomarEntorno  Si las credenciales llegaron sin saber su entorno, se toma el que diga la API. */
    public function facturacion(Empresa $empresa, bool $tomarEntorno = false): void
    {
        $conexion = $empresa->conexion ?? throw new ConfiguracionInvalida('Primero guarda los datos de la conexión.');

        if ($conexion->desconectada()) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} está desconectada: conéctala con sus credenciales antes de probar.");
        }
        $ruc = $empresa->ruc ?? throw new ConfiguracionInvalida("Primero registra el RUC de {$empresa->nombre()}.");

        $conexion->forceFill(['verificada_at' => null])->save();
        $datos = $this->facturacion->empresa($conexion);

        if (($datos['ruc'] ?? null) !== $ruc) {
            throw new ConfiguracionInvalida("La API respondió, pero las credenciales no corresponden al RUC {$ruc}.");
        }

        $entorno = Entorno::tryFrom(is_string($datos['entorno'] ?? null) ? $datos['entorno'] : '');

        if ($tomarEntorno && $entorno !== null) {
            $conexion->entorno = $entorno;
        } elseif ($entorno !== null && $entorno !== $conexion->entorno) {
            throw new ConfiguracionInvalida('La API respondió, pero está configurada en otro entorno. Revisa si es de pruebas o de producción.');
        }

        $conexion->forceFill(['verificada_at' => now(), 'pausada_at' => null, 'pausa_motivo' => null])->save();
    }

    public function documentos(): void
    {
        $conexion = ConexionDocumentos::actual() ?? throw new ConfiguracionInvalida('Primero guarda el token.');
        $ruc = Empresa::query()->whereNotNull('ruc')->orderBy('id')->value('ruc') ?? throw new ConfiguracionInvalida('Primero registra el RUC de una empresa.');

        $conexion->forceFill(['verificada_at' => null])->save();
        $this->documentos->ruc($conexion, (string) $ruc);
        $conexion->forceFill(['verificada_at' => now()])->save();
    }
}
