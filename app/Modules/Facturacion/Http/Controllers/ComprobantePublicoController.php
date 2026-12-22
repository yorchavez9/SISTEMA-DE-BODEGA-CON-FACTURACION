<?php

namespace App\Modules\Facturacion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Services\RepresentacionImpresa;
use Illuminate\Http\Response;

/**
 * El PDF que recibe el cliente por WhatsApp. La ruta exige una firma que solo
 * el sistema genera y que vence: sin ella no se abre ningún comprobante.
 */
class ComprobantePublicoController extends Controller
{
    public function __invoke(Comprobante $comprobante, RepresentacionImpresa $pdf): Response
    {
        // Anulado después de enviarlo: el enlace deja de mostrarlo.
        abort_unless($comprobante->compartible(), 410, 'Este comprobante ya no está disponible.');

        try {
            return $pdf->respuesta($comprobante, 'a4');
        } catch (FallaDeFacturacion) {
            abort(503, 'El comprobante no se puede mostrar ahora. Inténtalo en unos minutos.');
        }
    }
}
