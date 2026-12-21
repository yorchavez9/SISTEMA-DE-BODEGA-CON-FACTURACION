<?php

namespace App\Modules\Ventas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Services\ReglasDePago;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Actions\CobrarFiado;
use App\Modules\Ventas\Models\Abono;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Deudas de los clientes en toda la empresa: se pueden pagar en cualquier sucursal. */
class FiadoController extends Controller
{
    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $hoy = today()->toDateString();
        $deuda = Venta::query()->where('saldo', '>', 0);
        $clientes = Cliente::query()
            ->buscar($buscar)
            ->whereIn('id', (clone $deuda)->select('cliente_id'))
            ->orderBy('nombre')->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $porCliente = (clone $deuda)->with('sucursal')->whereIn('cliente_id', $clientes->pluck('id'))->orderBy('id')->get()->groupBy('cliente_id');

        return Inertia::render('ventas/fiados', [
            'filtros' => ['buscar' => $buscar],
            'resumen' => [
                'deuda' => (string) Dinero::de((string) (clone $deuda)->sum('saldo')),
                'vencido' => (string) Dinero::de((string) (clone $deuda)->where('vence_el', '<', $hoy)->sum('saldo')),
            ],
            'metodos' => MetodoPago::query()->where('activo', true)->orderBy('id')->get(['id', 'nombre', 'requiere_referencia']),
            'clientes' => $clientes
                ->through(function (Cliente $cliente) use ($hoy, $porCliente): array {
                    $ventas = $porCliente->get($cliente->id, collect());

                    return [
                        ...$cliente->only(['id', 'nombre', 'telefono', 'limite_credito']),
                        'deuda' => (string) $ventas->reduce(fn (Dinero $suma, Venta $venta): Dinero => $suma->sumar(Dinero::de($venta->saldo)), Dinero::cero()),
                        'ventas' => $ventas->map(fn (Venta $venta): array => [
                            ...$venta->only(['id', 'total', 'saldo']),
                            'nombre' => $venta->nombre(),
                            'sucursal' => $venta->sucursal->nombre,
                            'fecha' => $venta->created_at->toIso8601String(),
                            'vence_el' => $venta->vence_el?->toDateString(),
                            'vencida' => $venta->vence_el !== null && $venta->vence_el->toDateString() < $hoy,
                        ]),
                    ];
                }),
        ]);
    }

    public function abonar(Request $request, Cliente $cliente, CobrarFiado $accion): RedirectResponse
    {
        $datos = $request->validate([
            'monto' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999999'],
            ...ReglasDePago::reglas($request),
        ]);

        $accion->abonar(
            $request->user(),
            $this->activa->exigir($request->user()),
            $cliente,
            Dinero::de((string) $datos['monto']),
            MetodoPago::query()->findOrFail($request->integer('metodo_pago_id')),
            $datos['referencia'] ?? null,
        );

        return $this->listo('Abono registrado.');
    }

    public function anular(Request $request, Abono $abono, CobrarFiado $accion): RedirectResponse
    {
        $accion->anular($request->user(), $this->activa->exigir($request->user()), $abono);

        return $this->listo('Abono anulado.');
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back(fallback: route('fiados.index'));
    }
}
