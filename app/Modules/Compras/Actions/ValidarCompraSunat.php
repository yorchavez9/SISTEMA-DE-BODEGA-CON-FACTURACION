<?php

namespace App\Modules\Compras\Actions;

use App\Modules\Compras\Exceptions\OperacionDeCompraInvalida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Facturacion\Enums\TipoFalla;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;

/**
 * Pregunta a SUNAT, por medio de la API de facturación, si el comprobante del
 * proveedor existe y está vigente. Solo guarda lo que la API respondió.
 */
class ValidarCompraSunat
{
    /** Lo que se guarda de la respuesta; el resto no hace falta. */
    private const array CAMPOS = ['encontrado', 'mensaje', 'estado_cp', 'estado_cp_descripcion', 'estado_ruc', 'estado_ruc_descripcion', 'cond_domi_ruc', 'cond_domi_ruc_descripcion', 'observaciones'];

    public function __construct(private readonly ApiSunatClient $api) {}

    public function ejecutar(Compra $compra): Compra
    {
        $compra->loadMissing(['proveedor', 'sucursal']);

        if (($motivo = $compra->motivoParaNoValidar()) !== null) {
            throw new OperacionDeCompraInvalida($motivo);
        }

        $conexion = ConexionFacturacion::deEmpresa($compra->sucursal->empresa_id)
            ?? throw new OperacionDeCompraInvalida('Primero conecta la API de facturación en Configuración.');

        try {
            $respuesta = $this->api->consultarCpe($conexion, [
                'ruc_emisor' => (string) $compra->proveedor->num_doc,
                'tipo_doc' => $compra->tipo_comprobante->value,
                'serie' => (string) $compra->serie,
                'correlativo' => (int) $compra->numero,
                'fecha_emision' => $compra->fecha->format('d/m/Y'),
                'monto' => $compra->total,
            ]);
        } catch (FallaDeFacturacion $falla) {
            throw $this->explicar($falla);
        }

        // Sin «encontrado», la respuesta no dice nada que se pueda creer.
        if (! is_bool($respuesta['encontrado'] ?? null)) {
            throw new OperacionDeCompraInvalida('La API de facturación dio una respuesta que no se entiende. Vuelve a intentarlo más tarde.');
        }

        $compra->forceFill([
            'sunat' => array_intersect_key($respuesta, array_flip(self::CAMPOS)),
            'sunat_consultada_at' => now(),
        ])->save();

        return $compra;
    }

    /**
     * Esta consulta usa credenciales propias de SUNAT (Consulta Integrada
     * CPE), distintas de las de emisión: se explica qué falta.
     */
    private function explicar(FallaDeFacturacion $falla): FallaDeFacturacion
    {
        return match (true) {
            str_contains($falla->getMessage(), 'client_id') => new FallaDeFacturacion(
                'Falta registrar en la API las credenciales de la Consulta Integrada CPE. Se generan en Clave SOL: Empresas, Comprobantes de pago, Consulta Integrada CPE, API.',
                TipoFalla::Datos,
            ),
            $falla->tipo === TipoFalla::Acceso => new FallaDeFacturacion(
                'Se rechazaron las credenciales: revisa la conexión con la API de facturación y las credenciales de la Consulta Integrada CPE.',
                TipoFalla::Acceso,
            ),
            default => $falla,
        };
    }
}
