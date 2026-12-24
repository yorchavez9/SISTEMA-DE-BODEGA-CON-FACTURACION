<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un doble clic o un reintento de la red no registra dos veces lo mismo: el
 * mismo usuario enviando exactamente los mismos datos a la misma dirección en
 * pocos segundos se toma como un solo envío. Para operaciones que mueven dinero
 * o stock y no tienen su propia clave de idempotencia.
 */
class EvitarDobleEnvio
{
    private const int SEGUNDOS = 10;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user()?->getAuthIdentifier();

        if ($usuario === null) {
            return $next($request);
        }

        $huella = hash('sha256', json_encode([$request->method(), $request->path(), $request->except('_token')], JSON_THROW_ON_ERROR));
        $clave = "envio:{$usuario}:{$huella}";

        if (! Cache::add($clave, true, self::SEGUNDOS)) {
            $mensaje = 'Eso ya se estaba registrando. Revisa la lista antes de volver a intentarlo.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $mensaje, 'errors' => ['general' => [$mensaje]]], 409);
            }

            Inertia::flash('toast', ['type' => 'warning', 'message' => $mensaje]);

            return back();
        }

        $respuesta = $next($request);

        // Si no se registró (datos inválidos, un error), se puede corregir y enviar de inmediato.
        if ($this->fallo($respuesta)) {
            Cache::forget($clave);
        }

        return $respuesta;
    }

    /** La acción no se completó: un error, datos rechazados o un aviso de error. */
    private function fallo(Response $respuesta): bool
    {
        if (! $respuesta->isSuccessful() && ! $respuesta->isRedirection()) {
            return true;
        }

        $aviso = Inertia::getFlashed()['toast'] ?? null;

        return session()->has('errors') || (is_array($aviso) && ($aviso['type'] ?? null) === 'error');
    }
}
