<?php

namespace App\Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compras\Services\PedidoSugerido;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\Celular;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lo que conviene comprar en la sucursal activa, calculado al abrir la página. */
class PedidoSugeridoController extends Controller
{
    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request, PedidoSugerido $pedido): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        [$periodo, $cobertura] = $this->opciones($request);
        $verCostos = $request->user()->can(Permiso::CostosVer->value);

        return Inertia::render('compras/sugerido', [
            'sucursal' => $sucursal->nombre,
            'filtros' => ['periodo' => $periodo, 'cobertura' => $cobertura],
            'periodos' => PedidoSugerido::PERIODOS,
            'coberturas' => PedidoSugerido::COBERTURAS,
            'productos' => array_map(fn (array $fila): array => [
                ...$fila,
                'celular' => Celular::internacional($fila['telefono']),
                // Sin permiso, el costo no viaja al navegador.
                'costo' => $verCostos ? $fila['costo'] : null,
                'importe' => $verCostos ? $fila['importe'] : null,
            ], $pedido->calcular($sucursal, $periodo, $cobertura)),
        ]);
    }

    /** La lista para un proveedor, en la ticketera. Sin costos: es para pedir. */
    public function imprimir(Request $request, PedidoSugerido $pedido): View
    {
        $sucursal = $this->activa->exigir($request->user());
        [$periodo, $cobertura] = $this->opciones($request);
        $proveedor = $request->integer('proveedor') ?: null;

        $productos = array_values(array_filter(
            $pedido->calcular($sucursal, $periodo, $cobertura),
            fn (array $fila): bool => $fila['proveedor_id'] === $proveedor,
        ));
        abort_if($productos === [], 404);

        return view('compras.pedido', [
            'productos' => $productos,
            'proveedor' => $productos[0]['proveedor'] ?? 'Sin proveedor',
            'sucursal' => $sucursal,
            'empresa' => $sucursal->empresa,
            'impresion' => Configuracion::impresion(),
        ]);
    }

    /** @return array{0: int, 1: int} */
    private function opciones(Request $request): array
    {
        $datos = $request->validate([
            'periodo' => ['nullable', 'integer', Rule::in(PedidoSugerido::PERIODOS)],
            'cobertura' => ['nullable', 'integer', Rule::in(PedidoSugerido::COBERTURAS)],
        ]);

        return [(int) ($datos['periodo'] ?? 30), (int) ($datos['cobertura'] ?? 15)];
    }
}
