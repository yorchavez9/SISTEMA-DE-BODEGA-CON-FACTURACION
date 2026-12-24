<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // La cookie no va cifrada y termina dentro de un script: solo valores conocidos.
        $apariencia = $request->cookie('appearance');

        View::share('appearance', in_array($apariencia, ['light', 'dark', 'system'], true) ? $apariencia : 'system');

        return $next($request);
    }
}
