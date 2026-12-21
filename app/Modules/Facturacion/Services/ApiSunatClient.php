<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Rules\UrlDeApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Único punto de salida hacia la API de facturación. Nunca se llama dentro de
 * una transacción.
 */
class ApiSunatClient
{
    /** @return array<string, mixed> */
    public function empresa(ConexionFacturacion $conexion): array
    {
        return $this->enviar($conexion, 'GET', '/empresa');
    }

    /** @param  array<string, mixed>  $datos */
    public function actualizarEmpresa(ConexionFacturacion $conexion, array $datos): void
    {
        $this->enviar($conexion, 'PUT', '/empresa', $datos);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed> El contenido de `datos` en la respuesta.
     */
    private function enviar(ConexionFacturacion $conexion, string $metodo, string $ruta, array $datos = []): array
    {
        if (! UrlDeApi::esSegura($conexion->base_url)) {
            throw new FallaDeFacturacion('La dirección de la API de facturación no es válida.');
        }

        try {
            $respuesta = Http::baseUrl($conexion->base_url)
                ->withHeaders(['X-Api-Key' => $conexion->api_key, 'X-Api-Secret' => $conexion->api_secret])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(30)
                ->withoutRedirecting()
                ->send($metodo, $ruta, $datos === [] ? [] : ['json' => $datos]);
        } catch (ConnectionException) {
            throw new FallaDeFacturacion('La API de facturación no respondió. Revisa la dirección o vuelve a intentarlo.');
        }

        if (in_array($respuesta->status(), [401, 403], true)) {
            throw new FallaDeFacturacion('La API de facturación rechazó las credenciales.');
        }

        if (! $respuesta->successful() || $respuesta->json('estado') !== 'exito') {
            $mensaje = $respuesta->json('mensaje');

            throw new FallaDeFacturacion(is_string($mensaje) && $mensaje !== ''
                ? 'La API de facturación respondió: '.Str::limit($mensaje, 200)
                : "La API de facturación devolvió un error ({$respuesta->status()}).");
        }

        $contenido = $respuesta->json('datos');

        return is_array($contenido) ? $contenido : [];
    }
}
