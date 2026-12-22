<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Actions\ProbarConexiones;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Mascara;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Servicios externos comunes a todas las empresas. La API de facturación se
 * configura en cada empresa. Las credenciales solo llegan enmascaradas.
 */
class ConexionController extends Controller
{
    public function index(): Response
    {
        $documentos = ConexionDocumentos::actual();

        return Inertia::render('configuracion/conexiones', [
            'documentos' => $documentos ? [
                'token' => Mascara::de($documentos->token),
                'verificada_at' => $documentos->verificada_at?->toIso8601String(),
            ] : null,
            'tieneRuc' => Empresa::query()->whereNotNull('ruc')->exists(),
        ]);
    }

    public function documentos(Request $request, GuardarAuditado $guardar, Auditor $auditor): RedirectResponse
    {
        $datos = $request->validate(['token' => ['required', 'string', 'max:1000']]);
        $conexion = ConexionDocumentos::actual() ?? new ConexionDocumentos;
        $conexion->verificada_at = null;

        $guardar->ejecutar($request->user(), $conexion, $datos, AccionAuditada::ConexionActualizada, 'APIsPERU', function () use ($request, $conexion, $auditor): void {
            $auditor->registrar(AccionAuditada::CredencialesReemplazadas, $request->user(), $conexion, 'APIsPERU');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token guardado. Pruébalo para verificarlo.']);

        return back();
    }

    public function probarDocumentos(ProbarConexiones $probar): RedirectResponse
    {
        $probar->documentos();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'APIsPERU respondió correctamente.']);

        return back();
    }
}
