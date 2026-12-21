<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifica cada petición. El código aparece en los registros, incluidos los
 * de los trabajos que despacha, y en la página de error.
 */
class AsignarReferencia
{
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('referencia', Str::upper(Str::random(8)));

        return $next($request);
    }
}
