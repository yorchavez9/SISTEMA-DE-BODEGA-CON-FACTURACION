<?php

namespace App\Modules\Documentos\Services;

use App\Modules\Documentos\Exceptions\FallaDeConsulta;
use App\Modules\Documentos\Models\ConexionDocumentos;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ApisPeruClient
{
    /** @return array<string, mixed> */
    public function dni(ConexionDocumentos $conexion, string $dni): array
    {
        return $this->consultar($conexion, "/dni/{$dni}", 'nombres');
    }

    /** @return array<string, mixed> */
    public function ruc(ConexionDocumentos $conexion, string $ruc): array
    {
        return $this->consultar($conexion, "/ruc/{$ruc}", 'razonSocial');
    }

    /** @return array<string, mixed> */
    private function consultar(ConexionDocumentos $conexion, string $ruta, string $campoObligatorio): array
    {
        try {
            $respuesta = Http::baseUrl(config()->string('bodega.apisperu.url'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(5)
                ->withoutRedirecting()
                ->get($ruta, ['token' => $conexion->token]);
        } catch (ConnectionException) {
            // No se encadena la original: su mensaje incluye la URL con el token.
            throw new FallaDeConsulta('APIsPERU no respondió. Vuelve a intentarlo en un momento.');
        }

        if (in_array($respuesta->status(), [401, 403], true)) {
            throw new FallaDeConsulta('APIsPERU rechazó el token.');
        }

        // Los errores también llegan con HTTP 200: solo vale si trae el dato pedido.
        $datos = $respuesta->json();

        if (! $respuesta->successful() || ! is_array($datos) || blank($datos[$campoObligatorio] ?? null)) {
            throw new FallaDeConsulta('APIsPERU no devolvió datos para ese número.');
        }

        return $datos;
    }
}
