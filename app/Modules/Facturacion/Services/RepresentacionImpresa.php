<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use Illuminate\Http\Response;

/** PDF que genera la API, con el código QR y el resumen de la firma. */
class RepresentacionImpresa
{
    public function __construct(private readonly ApiSunatClient $api) {}

    /** @param  'a4'|'ticket-80'|'ticket-58'  $formato */
    public function respuesta(Comprobante $comprobante, string $formato, bool $descargar = false): Response
    {
        return response($this->contenido($comprobante, $formato), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($descargar ? 'attachment' : 'inline')."; filename=\"{$comprobante->numero()}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param  'a4'|'ticket-80'|'ticket-58'  $formato */
    public function contenido(Comprobante $comprobante, string $formato): string
    {
        $conexion = ConexionFacturacion::deEmpresa($comprobante->empresa_id);

        if (! $comprobante->tienePdf() || $conexion?->verificada_at === null || $conexion->entorno !== $comprobante->entorno) {
            throw new FallaDeFacturacion('El PDF todavía no está disponible.');
        }

        return $this->api->archivo($conexion, $comprobante, 'pdf', $formato);
    }
}
