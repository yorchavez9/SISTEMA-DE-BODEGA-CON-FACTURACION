<?php

namespace App\Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compras\Services\ConciliacionSire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Compras del mes frente a las que SUNAT tiene en el SIRE. */
class ConciliacionSireController extends Controller
{
    public function index(Request $request, ConciliacionSire $conciliacion): Response
    {
        $periodo = $this->periodo($request, opcional: true);

        return Inertia::render('compras/conciliar-sunat', [
            'periodo' => $periodo,
            'periodos' => ConciliacionSire::periodos(),
            // SUNAT puede tardar: la página se pinta y el cruce llega después.
            'conciliacion' => Inertia::defer(fn (): array => $conciliacion->estado($periodo)),
        ]);
    }

    public function pedir(Request $request, ConciliacionSire $conciliacion): RedirectResponse
    {
        $periodo = $this->periodo($request);
        $conciliacion->pedir($periodo);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pedido a SUNAT. Suele tardar unos minutos: vuelve a revisar en un rato.']);

        return to_route('compras.conciliar', ['periodo' => $periodo]);
    }

    private function periodo(Request $request, bool $opcional = false): string
    {
        $validos = array_column(ConciliacionSire::periodos(), 'valor');

        if ($opcional && ! in_array($request->query('periodo'), $validos, true)) {
            return ConciliacionSire::periodoPredeterminado();
        }

        return $request->validate(['periodo' => ['required', Rule::in($validos)]])['periodo'];
    }
}
