<?php

namespace App\Http\Controllers;

use App\Support\EstadoCola;
use Inertia\Inertia;
use Inertia\Response;

class InicioController extends Controller
{
    public function __invoke(EstadoCola $cola): Response
    {
        return Inertia::render('dashboard', [
            'cola' => [
                'activa' => $cola->activa(),
                'ultimo_latido' => $cola->ultimoLatido()?->toIso8601String(),
            ],
        ]);
    }
}
