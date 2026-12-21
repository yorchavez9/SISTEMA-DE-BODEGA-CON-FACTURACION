<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Actions\ProbarConexiones;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Rules\UrlDeApi;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Mascara;
use App\Support\Opciones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Credenciales de servicios externos. Al navegador solo llegan enmascaradas. */
class ConexionController extends Controller
{
    public function index(): Response
    {
        $facturacion = ConexionFacturacion::actual();
        $documentos = ConexionDocumentos::actual();

        return Inertia::render('configuracion/conexiones', [
            'facturacion' => $facturacion ? [
                'base_url' => $facturacion->base_url,
                'api_key' => Mascara::de($facturacion->api_key),
                'api_secret' => Mascara::de($facturacion->api_secret),
                'entorno' => $facturacion->entorno->value,
                'entorno_nombre' => $facturacion->entorno->etiqueta(),
                'verificada_at' => $facturacion->verificada_at?->toIso8601String(),
            ] : null,
            'documentos' => $documentos ? [
                'token' => Mascara::de($documentos->token),
                'verificada_at' => $documentos->verificada_at?->toIso8601String(),
            ] : null,
            'entornos' => Opciones::de(Entorno::class),
            'tieneRuc' => Empresa::actual()->ruc !== null,
        ]);
    }

    public function facturacion(Request $request, GuardarAuditado $guardar, Auditor $auditor): RedirectResponse
    {
        $conexion = ConexionFacturacion::actual() ?? new ConexionFacturacion;
        $request->merge(['base_url' => rtrim($request->string('base_url')->trim()->toString(), '/')]);

        // Con otra dirección se piden de nuevo: las guardadas no deben enviarse a un servidor distinto.
        $exigir = ! $conexion->exists || $conexion->base_url !== $request->input('base_url');
        $pasaAProduccion = $request->input('entorno') === Entorno::Produccion->value
            && (! $conexion->exists || $conexion->entorno !== Entorno::Produccion);

        $datos = $request->validate([
            'base_url' => ['required', 'string', 'max:255', new UrlDeApi],
            'api_key' => [Rule::requiredIf($exigir || $conexion->api_key === ''), 'nullable', 'string', 'max:500'],
            'api_secret' => [Rule::requiredIf($exigir || $conexion->api_secret === ''), 'nullable', 'string', 'max:500'],
            'entorno' => ['required', Rule::enum(Entorno::class)],
            'confirmado' => [$pasaAProduccion ? 'accepted' : 'exclude'],
        ], [
            'api_key.required' => 'Escribe la API key de esta dirección.',
            'api_secret.required' => 'Escribe el API secret de esta dirección.',
            'confirmado.accepted' => 'Confirma que emitirás comprobantes reales.',
        ]);

        $otroDestino = $conexion->exists && ($exigir || $conexion->entorno->value !== $datos['entorno']);

        if ($otroDestino && Comprobante::query()->whereIn('estado', EstadoComprobante::enProceso())->exists()) {
            throw new ConfiguracionInvalida('Hay comprobantes en proceso en la conexión actual. Espera a que terminen antes de cambiar la dirección o el entorno.');
        }

        unset($datos['confirmado']);
        $datos = array_filter($datos, filled(...));
        $conexion->verificada_at = null;

        $guardar->ejecutar($request->user(), $conexion, $datos, AccionAuditada::ConexionActualizada, 'API de facturación', function () use ($request, $conexion, $datos, $auditor, $otroDestino): void {
            Empresa::query()->update(['sincronizada_at' => null]);

            if ($otroDestino) {
                Serie::query()->update(['sincronizada_at' => null]);
            }

            if (isset($datos['api_key']) || isset($datos['api_secret'])) {
                $auditor->registrar(AccionAuditada::CredencialesReemplazadas, $request->user(), $conexion, 'API de facturación');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conexión guardada. Pruébala para verificarla.']);

        return back();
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

    public function probarFacturacion(ProbarConexiones $probar): RedirectResponse
    {
        $probar->facturacion();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La API de facturación respondió correctamente.']);

        return back();
    }

    public function probarDocumentos(ProbarConexiones $probar): RedirectResponse
    {
        $probar->documentos();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'APIsPERU respondió correctamente.']);

        return back();
    }
}
