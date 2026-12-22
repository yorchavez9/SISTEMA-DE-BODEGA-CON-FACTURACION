<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Configuración no tiene portada propia: abre la primera sección permitida. */
class ConfiguracionController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        return match (true) {
            (bool) $usuario?->can(Permiso::ConfiguracionGestionar->value) => to_route('configuracion.empresas.index'),
            (bool) $usuario?->can(Permiso::ConexionesGestionar->value) => to_route('conexiones.index'),
            default => abort(403),
        };
    }
}
