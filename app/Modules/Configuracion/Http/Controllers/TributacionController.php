<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\CambiarTributacion;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Régimen, IGV y envío de boletas de cada empresa. */
class TributacionController extends Controller
{
    public function tributacion(Request $request, Empresa $empresa, CambiarTributacion $accion): RedirectResponse
    {
        $datos = $request->validate([
            'regimen' => ['required', Rule::enum(Regimen::class)],
            'nrus_categoria' => ['nullable', 'required_if:regimen,rus', Rule::in([1, 2])],
            'igv_tasa' => ['exclude_if:regimen,rus', 'required', Rule::in(config()->array('bodega.igv_tasas'))],
            'confirmado' => ['accepted'],
        ], [
            'nrus_categoria.required_if' => 'Elige la categoría del Nuevo RUS.',
            'confirmado.accepted' => 'Marca la casilla para confirmar.',
        ]);

        $sincronizado = $accion->ejecutar(
            $request->user(),
            $empresa,
            Regimen::from($datos['regimen']),
            isset($datos['nrus_categoria']) ? (int) $datos['nrus_categoria'] : null,
            $datos['igv_tasa'] ?? '0.00',
        );

        Inertia::flash('toast', $sincronizado
            ? ['type' => 'success', 'message' => 'Régimen e IGV guardados y confirmados por la API.']
            : ['type' => 'info', 'message' => 'Régimen e IGV guardados. Se enviarán a la API al conectar la empresa.']);

        return back();
    }

    public function boletas(Request $request, Empresa $empresa, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'modo_envio_boletas' => ['required', Rule::enum(ModoEnvioBoletas::class)],
            'hora_resumen' => ['required', 'date_format:H:i'],
        ]);

        $guardar->ejecutar($request->user(), $empresa, $datos, AccionAuditada::PreferenciasActualizadas, "Envío de boletas de {$empresa->nombre()}");

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Envío de boletas guardado.']);

        return back();
    }

    public function detracciones(Request $request, Empresa $empresa, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'cuenta_detracciones' => ['nullable', 'string', 'regex:/^\d{8,20}$/D'],
        ], ['cuenta_detracciones.regex' => 'Escribe solo los números de la cuenta, sin guiones ni espacios.']);

        $guardar->ejecutar($request->user(), $empresa, ['cuenta_detracciones' => $datos['cuenta_detracciones'] ?? null], AccionAuditada::PreferenciasActualizadas, "Cuenta de detracciones de {$empresa->nombre()}");

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cuenta de detracciones guardada.']);

        return back();
    }
}
