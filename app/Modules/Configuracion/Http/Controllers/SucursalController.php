<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SucursalController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('configuracion/sucursales', [
            'sucursales' => Sucursal::query()->orderBy('cod_local')->get()
                ->map(fn (Sucursal $sucursal): array => [
                    ...$sucursal->only(['id', 'nombre', 'cod_local', 'direccion', 'ubigeo', 'telefono', 'activa']),
                    'principal' => $sucursal->esPrincipal(),
                ]),
        ]);
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $this->validar($request);

        $guardar->ejecutar($request->user(), new Sucursal, $datos, AccionAuditada::SucursalCreada, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sucursal creada.']);

        return back();
    }

    public function update(Request $request, Sucursal $sucursal, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $this->validar($request, $sucursal);

        if ($sucursal->esPrincipal() && ($datos['cod_local'] !== Sucursal::COD_PRINCIPAL || ! $datos['activa'])) {
            throw new ConfiguracionInvalida('La sucursal principal conserva el código 0000 y no se desactiva.');
        }

        $guardar->ejecutar($request->user(), $sucursal, $datos, AccionAuditada::SucursalActualizada, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sucursal actualizada.']);

        return back();
    }

    public function activar(Request $request, SucursalActiva $activa): RedirectResponse
    {
        $sucursal = Sucursal::query()->findOrFail($request->integer('sucursal'));

        $activa->cambiar($request->user(), $sucursal);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ahora trabajas en {$sucursal->nombre}."]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Sucursal $sucursal = null): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('sucursales')->ignore($sucursal)],
            'cod_local' => ['required', 'string', 'regex:/^\d{4}$/D', Rule::unique('sucursales')->ignore($sucursal)],
            'direccion' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'string', 'regex:/^\d{6}$/D'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'activa' => ['required', 'boolean'],
        ]);
    }
}
