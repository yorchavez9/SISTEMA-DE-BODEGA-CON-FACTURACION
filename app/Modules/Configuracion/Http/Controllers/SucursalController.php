<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarSucursal;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Establecimientos de cada empresa: donde se vende, se guarda stock y se emite. */
class SucursalController extends Controller
{
    public function index(Request $request): Response
    {
        $empresa = $request->integer('empresa') ?: null;

        return Inertia::render('configuracion/sucursales', [
            'filtros' => ['empresa' => $empresa],
            'sucursales' => Sucursal::query()->with('empresa')
                ->withExists('series as usada')
                ->when($empresa, fn ($consulta) => $consulta->where('empresa_id', $empresa))
                ->orderBy('empresa_id')->orderBy('cod_local')->get()
                ->map(fn (Sucursal $sucursal): array => [
                    ...$sucursal->only(['id', 'empresa_id', 'nombre', 'cod_local', 'direccion', 'ubigeo', 'telefono', 'activa']),
                    'empresa' => $sucursal->empresa->nombre(),
                    'empresa_activa' => $sucursal->empresa->activa,
                    'principal' => $sucursal->esPrincipal(),
                    'usada' => (bool) $sucursal->getAttribute('usada'),
                ]),
            'empresas' => Empresa::query()->orderByDesc('activa')->orderBy('id')->get()
                ->map(fn (Empresa $empresa): array => ['id' => $empresa->id, 'nombre' => $empresa->nombre(), 'ruc' => $empresa->ruc, 'activa' => $empresa->activa]),
        ]);
    }

    public function store(Request $request, GestionarSucursal $accion): RedirectResponse
    {
        $enApi = $accion->crear($request->user(), $this->validar($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => $enApi ? 'Sucursal creada aquí y en la API.' : 'Sucursal creada.']);

        return back();
    }

    public function update(Request $request, Sucursal $sucursal, GestionarSucursal $accion): RedirectResponse
    {
        $enApi = $accion->actualizar($request->user(), $sucursal, $this->validar($request, $sucursal));

        Inertia::flash('toast', ['type' => 'success', 'message' => $enApi ? 'Sucursal actualizada aquí y en la API.' : 'Sucursal actualizada.']);

        return back();
    }

    public function destroy(Request $request, Sucursal $sucursal, GestionarSucursal $accion): RedirectResponse
    {
        $accion->eliminar($request->user(), $sucursal);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$sucursal->nombre} eliminada."]);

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
            'empresa_id' => ['required', 'integer', Rule::exists('empresas', 'id')],
            'nombre' => ['required', 'string', 'max:100', Rule::unique('sucursales')->ignore($sucursal)],
            'cod_local' => [
                'required', 'string', 'regex:/^\d{4}$/D',
                Rule::unique('sucursales')->where('empresa_id', $request->integer('empresa_id'))->ignore($sucursal),
            ],
            'direccion' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'string', 'regex:/^\d{6}$/D'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'activa' => ['required', 'boolean'],
        ], [
            'nombre.unique' => 'Ya hay una sucursal con ese nombre.',
            'cod_local.regex' => 'Son 4 dígitos: el código de establecimiento que SUNAT le asignó.',
            'cod_local.unique' => 'Esta empresa ya tiene un local con ese código.',
        ]);
    }
}
