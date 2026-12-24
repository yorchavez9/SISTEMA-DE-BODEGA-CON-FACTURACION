<?php

namespace App\Http\Controllers;

use App\Modules\Configuracion\Services\PrimerosPasos;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Reportes\Queries\PanelDeInicio;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\EstadoCola;
use App\Support\Respaldo\Respaldo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InicioController extends Controller
{
    /** La copia es diaria; se dejan unas horas de margen. */
    public const int HORAS_SIN_RESPALDO = 30;

    public function __invoke(Request $request, EstadoCola $cola, SucursalActiva $activa, PanelDeInicio $panel, Respaldo $respaldo, PrimerosPasos $primeros): Response
    {
        $sucursal = $activa->obtener($request->user());

        return Inertia::render('dashboard', [
            'cola' => Gate::denies(Permiso::SistemaVerEstado->value) ? null : [
                'activa' => $cola->activa(),
                'ultimo_latido' => $cola->ultimoLatido()?->toIso8601String(),
            ],
            // Solo importa donde hay datos reales.
            'sin_respaldo' => app()->isProduction() && Gate::allows(Permiso::SistemaVerEstado->value)
                && ! ($respaldo->ultimo()?->isAfter(now()->subHours(self::HORAS_SIN_RESPALDO)) ?? false),
            // Una instalación nueva: qué falta para empezar a vender.
            'primeros_pasos' => $request->user()->esAdministrador() ? $primeros->pendientes() : null,
            // Quien administra todo debería entrar con algo más que la contraseña.
            'sin_doble_factor' => $request->user()->esAdministrador() && $request->user()->two_factor_confirmed_at === null,
            // Se puede entrar sin sucursal asignada: no hay nada que resumir.
            'panel' => $sucursal === null ? null : $panel->datos($request->user(), $sucursal, $request->only(['periodo', 'desde', 'hasta', 'sucursal', 'tipo'])),
        ]);
    }
}
