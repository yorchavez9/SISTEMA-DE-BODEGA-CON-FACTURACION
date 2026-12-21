<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Documentos\Models\ConexionDocumentos;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Rules\Ruc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmpresaController extends Controller
{
    private const array CAMPOS = [
        'ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'telefono', 'email',
    ];

    public function edit(): Response
    {
        $empresa = Empresa::actual();

        return Inertia::render('configuracion/empresa', [
            'empresa' => $empresa->only(self::CAMPOS),
            // La versión evita que el navegador muestre el logo anterior.
            'logo' => $empresa->logo_path ? route('configuracion.logo', ['v' => md5($empresa->logo_path)]) : null,
        ]);
    }

    public function update(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'ruc' => ['required', 'string', new Ruc],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['nullable', 'string', 'max:255'],
            'direccion' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'string', 'regex:/^\d{6}$/D'],
            'departamento' => ['required', 'string', 'max:60'],
            'provincia' => ['required', 'string', 'max:60'],
            'distrito' => ['required', 'string', 'max:60'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ]);

        $empresa = Empresa::actual();
        $cambiaRuc = $empresa->ruc !== $datos['ruc'];

        if ($cambiaRuc) {
            $empresa->sincronizada_at = null;
        }

        $guardar->ejecutar($request->user(), $empresa, $datos, AccionAuditada::EmpresaActualizada, $datos['razon_social'], function () use ($cambiaRuc): void {
            // Las conexiones se verificaron contra el RUC anterior.
            if ($cambiaRuc) {
                ConexionFacturacion::query()->update(['verificada_at' => null]);
                ConexionDocumentos::query()->update(['verificada_at' => null]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos de la empresa guardados.']);

        return back();
    }

    public function guardarLogo(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:max_width=3000,max_height=3000'],
        ]);

        $empresa = Empresa::actual();
        $anterior = $empresa->logo_path;
        $ruta = $request->file('logo')->store('empresa', 'local');

        $guardar->ejecutar($request->user(), $empresa, ['logo_path' => $ruta], AccionAuditada::EmpresaActualizada, 'Logo');

        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo actualizado.']);

        return back();
    }

    public function logo(): StreamedResponse
    {
        $ruta = Empresa::actual()->logo_path;

        abort_if($ruta === null || Storage::disk('local')->missing($ruta), 404);

        return Storage::disk('local')->response($ruta);
    }
}
