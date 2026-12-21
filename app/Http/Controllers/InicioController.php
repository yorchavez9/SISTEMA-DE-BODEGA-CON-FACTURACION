<?php

namespace App\Http\Controllers;

use App\Modules\Seguridad\Enums\Permiso;
use App\Support\EstadoCola;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InicioController extends Controller
{
    public function __invoke(EstadoCola $cola): Response
    {
        return Inertia::render('dashboard', [
            'cola' => Gate::denies(Permiso::SistemaVerEstado->value) ? null : [
                'activa' => $cola->activa(),
                'ultimo_latido' => $cola->ultimoLatido()?->toIso8601String(),
            ],
        ]);
    }
}
