<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class CabecerasDeSeguridad
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        // Solo corren los scripts que el propio sistema marca con este número de un solo uso.
        $nonce = Vite::useCspNonce();

        $respuesta = $next($request);
        $cabeceras = $respuesta->headers;

        // Ninguna otra web puede mostrar el sistema dentro de la suya; el ticket sí usa un marco propio.
        $cabeceras->set('X-Frame-Options', 'SAMEORIGIN');
        $cabeceras->set('Content-Security-Policy', $this->politica($nonce));
        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'same-origin');
        $cabeceras->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $cabeceras->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && app()->isProduction()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $respuesta;
    }

    /**
     * Todo se sirve desde el propio sistema. Un script inyectado no corre aunque
     * llegara a la página. Los estilos en línea se permiten: los usan los
     * componentes y no ejecutan código.
     */
    private function politica(string $nonce): string
    {
        // Al desarrollar, Vite sirve los archivos desde otro puerto y recarga por websocket.
        // Una CSP no admite direcciones IPv6 ([::1]); en ese caso, solo al desarrollar, se permite el esquema.
        $vite = Vite::isRunningHot() ? trim((string) file_get_contents(Vite::hotFile())) : '';
        $vite = str_contains($vite, '[') ? 'http: https:' : $vite;
        $socket = $vite === '' ? '' : ($vite === 'http: https:' ? 'ws: wss:' : preg_replace('#^http#', 'ws', $vite));

        return implode('; ', [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' {$vite}"),
            trim("style-src 'self' 'unsafe-inline' {$vite}"),
            "img-src 'self' data: blob:",
            trim("font-src 'self' data: {$vite}"),
            trim("connect-src 'self' {$vite} {$socket}"),
            "frame-src 'self' blob:",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
