<?php

namespace App\Modules\Ventas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Services\ReglasDePago;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Actions\CobrarFiado;
use App\Modules\Ventas\Enums\CanalRecordatorio;
use App\Modules\Ventas\Models\Abono;
use App\Modules\Ventas\Models\RecordatorioDeuda;
use App\Modules\Ventas\Models\Venta;
use App\Support\Celular;
use App\Support\Dinero;
use App\Support\Orden;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Deudas de los clientes en toda la empresa: se pueden pagar en cualquier sucursal. */
class FiadoController extends Controller
{
    private const array VISTAS = ['todos', 'vencidos', 'por_vencer'];

    /** "Por vencer": lo que vence dentro de esta semana. */
    private const int DIAS_POR_VENCER = 7;

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $vista = in_array($request->query('ver'), self::VISTAS, true) ? (string) $request->query('ver') : 'todos';
        $hoy = today()->toDateString();
        $semana = today()->addDays(self::DIAS_POR_VENCER)->toDateString();
        $deuda = Venta::query()->where('saldo', '>', 0);
        $clientes = Cliente::query()
            ->buscar($buscar)
            ->whereIn('id', (clone $deuda)
                ->when($vista === 'vencidos', fn ($consulta) => $consulta->where('vence_el', '<', $hoy))
                ->when($vista === 'por_vencer', fn ($consulta) => $consulta->whereBetween('vence_el', [$hoy, $semana]))
                ->select('cliente_id'))
            ->orderBy('nombre')->orderBy('id')
            ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, [
                'cliente' => 'nombre',
                'limite' => 'limite_credito',
                'deuda' => Venta::query()->selectRaw('SUM(saldo)')->whereColumn('ventas.cliente_id', 'clientes.id'),
            ]))
            ->paginate(20)
            ->withQueryString();
        $porCliente = (clone $deuda)->with('sucursal')->whereIn('cliente_id', $clientes->pluck('id'))->orderBy('id')->get()->groupBy('cliente_id');
        $recordados = RecordatorioDeuda::query()->whereIn('id', RecordatorioDeuda::query()
            ->selectRaw('MAX(id)')->whereIn('cliente_id', $clientes->pluck('id'))->groupBy('cliente_id'))
            ->get()->keyBy('cliente_id');
        // Los fiados se cobran en cualquier sucursal: el mensaje firma la empresa en que se trabaja.
        $empresa = $this->activa->exigir($request->user())->empresa;

        return Inertia::render('ventas/fiados', [
            'filtros' => ['buscar' => $buscar, 'ver' => $vista],
            'plantilla' => Configuracion::avisos()['mensaje_cobro'],
            'negocio' => $empresa->nombre_comercial ?? $empresa->razon_social ?? config()->string('app.name'),
            'resumen' => [
                'deuda' => (string) Dinero::de((string) (clone $deuda)->sum('saldo')),
                'vencido' => (string) Dinero::de((string) (clone $deuda)->where('vence_el', '<', $hoy)->sum('saldo')),
            ],
            'metodos' => MetodoPago::query()->where('activo', true)->orderBy('id')->get()
                ->map(fn (MetodoPago $metodo): array => [
                    ...$metodo->only(['id', 'nombre', 'requiere_referencia']),
                    'efectivo' => $metodo->tipo === TipoMetodoPago::Efectivo,
                ]),
            'clientes' => $clientes
                ->through(function (Cliente $cliente) use ($hoy, $porCliente, $recordados): array {
                    $ventas = $porCliente->get($cliente->id, collect());
                    $recordado = $recordados->get($cliente->id);

                    return [
                        ...$cliente->only(['id', 'nombre', 'telefono', 'limite_credito']),
                        'deuda' => (string) $ventas->reduce(fn (Dinero $suma, Venta $venta): Dinero => $suma->sumar(Dinero::de($venta->saldo)), Dinero::cero()),
                        'celular' => Celular::internacional($cliente->telefono),
                        'recordado' => $recordado === null ? null : [
                            'fecha' => $recordado->created_at->toIso8601String(),
                            'canal' => $recordado->canal->etiqueta(),
                        ],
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

    /** El mensaje lo envía la persona desde su WhatsApp o lo pega donde quiera: aquí solo se anota. */
    public function recordar(Request $request, Cliente $cliente): JsonResponse
    {
        $datos = $request->validate(['canal' => ['required', Rule::enum(CanalRecordatorio::class)]]);
        $deuda = Dinero::de((string) Venta::query()->where('cliente_id', $cliente->id)->where('saldo', '>', 0)->sum('saldo'));

        if ($deuda->esCero()) {
            throw ValidationException::withMessages(['canal' => "{$cliente->nombre} ya no debe nada."]);
        }

        $recordatorio = RecordatorioDeuda::query()->create([
            'cliente_id' => $cliente->id,
            'user_id' => $request->user()->id,
            'canal' => $datos['canal'],
            'deuda' => (string) $deuda,
        ]);

        return response()->json(['fecha' => $recordatorio->created_at->toIso8601String(), 'canal' => $recordatorio->canal->etiqueta()]);
    }

    /** Para entregar en mano: lo pendiente, venta por venta. */
    public function estado(Request $request, Cliente $cliente): View
    {
        $ventas = Venta::query()->with('sucursal')->where('cliente_id', $cliente->id)->where('saldo', '>', 0)->orderBy('id')->get();
        abort_if($ventas->isEmpty(), 404);

        return view('ventas.estado-cuenta', [
            'cliente' => $cliente,
            'ventas' => $ventas,
            'deuda' => $ventas->reduce(fn (Dinero $suma, Venta $venta): Dinero => $suma->sumar(Dinero::de($venta->saldo)), Dinero::cero()),
            'empresa' => $this->activa->exigir($request->user())->empresa,
            'impresion' => Configuracion::impresion(),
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
