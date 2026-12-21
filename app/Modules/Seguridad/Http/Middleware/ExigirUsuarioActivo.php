<?php

namespace App\Modules\Seguridad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExigirUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->activo === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => __('auth.inactivo')]);
        }

        return $next($request);
    }
}
