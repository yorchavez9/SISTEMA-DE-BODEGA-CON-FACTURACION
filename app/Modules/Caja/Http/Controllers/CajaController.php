<?php

namespace App\Modules\Caja\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Support\Dinero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CajaController extends Controller
{
    public function abrir(Request $request, SucursalActiva $activa, CajaService $cajas): RedirectResponse
    {
        $sucursal = $activa->exigir($request->user());
        $datos = $request->validate([
            'caja_id' => ['required', 'integer', Rule::exists('cajas', 'id')->where('sucursal_id', $sucursal->id)],
            'monto_apertura' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
        ]);

        $cajas->abrir($request->user(), Caja::query()->findOrFail($request->integer('caja_id')), Dinero::de((string) $datos['monto_apertura']));

        return $this->listo('Caja abierta. Ya puedes vender.');
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, new Caja, $guardar);
    }

    public function update(Request $request, Caja $caja, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, $caja, $guardar);
    }

    private function guardar(Request $request, Caja $caja, GuardarAuditado $guardar): RedirectResponse
    {
        // La sucursal no cambia: las ventas de la caja quedarían en la equivocada.
        $sucursal = $caja->sucursal_id ?? $request->integer('sucursal_id');
        $datos = $request->validate([
            'sucursal_id' => $caja->exists ? ['exclude'] : ['required', 'integer', Rule::exists('sucursales', 'id')],
            'nombre' => ['required', 'string', 'max:50', Rule::unique('cajas')->where('sucursal_id', $sucursal)->ignore($caja)],
            'activa' => ['required', 'boolean'],
        ]);

        $guardar->ejecutar($request->user(), $caja, $datos, AccionAuditada::CajaGuardada, $datos['nombre']);

        return $this->listo('Caja guardada.');
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
