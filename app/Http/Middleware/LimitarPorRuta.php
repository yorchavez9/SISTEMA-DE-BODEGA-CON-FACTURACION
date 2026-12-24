<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:N,M` con un contador por ruta. El de Laravel cuenta por usuario
 * para todas las rutas a la vez: la campana de alertas, que consulta seguido,
 * agotaba el límite de cerrar la caja o de enviar un comprobante.
 */
class LimitarPorRuta extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $ruta = $request->route();
        $donde = $ruta === null ? $request->path() : ($ruta->getName() ?? $ruta->uri());

        return $donde.'|'.parent::resolveRequestSignature($request);
    }
}
