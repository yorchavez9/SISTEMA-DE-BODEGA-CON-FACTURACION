<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CabecerasDeSeguridad
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $cabeceras = $respuesta->headers;

        // Ninguna otra web puede mostrar el sistema dentro de la suya; el ticket sí usa un marco propio.
        $cabeceras->set('X-Frame-Options', 'SAMEORIGIN');
        $cabeceras->set('Content-Security-Policy', "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");
        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'same-origin');
        $cabeceras->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure() && app()->isProduction()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $respuesta;
    }
}
