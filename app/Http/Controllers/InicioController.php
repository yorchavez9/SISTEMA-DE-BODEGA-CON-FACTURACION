<?php

namespace App\Http\Controllers;

use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Reportes\Queries\PanelDeInicio;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\EstadoCola;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InicioController extends Controller
{
    public function __invoke(Request $request, EstadoCola $cola, SucursalActiva $activa, PanelDeInicio $panel): Response
    {
        $sucursal = $activa->obtener($request->user());

        return Inertia::render('dashboard', [
            'cola' => Gate::denies(Permiso::SistemaVerEstado->value) ? null : [
                'activa' => $cola->activa(),
                'ultimo_latido' => $cola->ultimoLatido()?->toIso8601String(),
            ],
            // Se puede entrar sin sucursal asignada: no hay nada que resumir.
            'panel' => $sucursal === null ? null : $panel->datos($request->user(), $sucursal),
        ]);
    }
}
