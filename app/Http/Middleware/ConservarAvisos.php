<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Para las consultas JSON que se hacen mientras se usa un formulario. Los
 * errores y avisos esperan en la sesión a la siguiente página; sin esto, una
 * búsqueda simultánea los consumiría y el envío rechazado parecería guardado.
 */
class ConservarAvisos
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $request->session()->reflash();

        return $next($request);
    }
}
