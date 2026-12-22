<?php

namespace App\Modules\Ventas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Actions\GuardarCotizacion;
use App\Modules\Ventas\Enums\EstadoCotizacion;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Cotizacion;
use App\Modules\Ventas\Models\CotizacionDetalle;
use App\Modules\Ventas\Services\ResumenCliente;
use App\Support\Celular;
use App\Support\Orden;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Presupuestos de la sucursal activa. Se arman en el punto de venta, se
 * imprimen o se envían, y al aceptarlos se cargan en el carrito para cobrar.
 */
class CotizacionController extends Controller
{
    /** Días de vigencia que se proponen y el máximo permitido. */
    public const int DIAS_VIGENCIA = 7;

    public const int DIAS_MAXIMOS = 90;

    private const array FILTROS = ['todas', 'vigentes', 'vencidas', 'vendidas', 'anuladas'];

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:200'],
            'filtro' => ['nullable', 'string'],
        ]);
        $buscar = trim($filtros['buscar'] ?? '');
        $filtro = in_array($filtros['filtro'] ?? '', self::FILTROS, true) ? $filtros['filtro'] : 'todas';
        $hoy = today()->toDateString();
        // «COT-000012», «cot12» o «12» buscan la misma cotización.
        $numero = (string) preg_replace('/^cot-?/i', '', $buscar);

        return Inertia::render('ventas/cotizaciones', [
            'filtros' => ['buscar' => $buscar, 'filtro' => $filtro],
            'cotizaciones' => Cotizacion::query()
                ->with(['cliente', 'usuario', 'detalles', 'venta'])
                ->where('sucursal_id', $sucursal->id)
                ->when($buscar !== '', fn ($consulta) => $consulta->where(fn ($grupo) => $grupo
                    ->whereHas('cliente', fn ($cliente) => $cliente->buscar($buscar))
                    ->when(ctype_digit($numero), fn ($porNumero) => $porNumero->orWhere('id', (int) $numero))))
                ->when($filtro === 'vigentes', fn ($consulta) => $consulta->where('estado', EstadoCotizacion::Vigente)->whereDate('vence_el', '>=', $hoy))
                ->when($filtro === 'vencidas', fn ($consulta) => $consulta->where('estado', EstadoCotizacion::Vigente)->whereDate('vence_el', '<', $hoy))
                ->when($filtro === 'vendidas', fn ($consulta) => $consulta->where('estado', EstadoCotizacion::Aceptada))
                ->when($filtro === 'anuladas', fn ($consulta) => $consulta->where('estado', EstadoCotizacion::Anulada))
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['cotizacion' => 'id', 'vence' => 'vence_el', 'total' => 'total']))
                ->paginate(20)
                ->withQueryString()
                ->through($this->fila(...)),
        ]);
    }

    public function store(Request $request, GuardarCotizacion $accion): JsonResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')],
            'dias' => ['required', 'integer', 'min:1', 'max:'.self::DIAS_MAXIMOS],
            'nota' => ['nullable', 'string', 'max:255'],
            'lineas' => ['required', 'array', 'list', 'max:200'],
            'lineas.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)],
            'lineas.*.presentacion_id' => ['nullable', 'integer'],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lineas.*.descuento' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
        ], [
            'lineas.required' => 'Agrega al menos un producto.',
            'lineas.*.producto_id.exists' => 'Un producto del carrito ya no está a la venta. Quítalo para continuar.',
        ]);
        $sucursal = $this->activa->exigir($request->user(), (int) $datos['sucursal_id']);

        $cotizacion = $accion->ejecutar(
            $request->user(),
            $sucursal,
            isset($datos['cliente_id']) ? Cliente::query()->findOrFail((int) $datos['cliente_id']) : null,
            CarbonImmutable::today()->addDays((int) $datos['dias']),
            $datos['nota'] ?? null,
            $datos['lineas'],
        );

        return response()->json(['id' => $cotizacion->id, 'numero' => $cotizacion->numero()]);
    }

    public function imprimir(Request $request, Cotizacion $cotizacion): View
    {
        $this->exigirVisible($request, $cotizacion);

        return view('ventas.cotizacion', [
            'cotizacion' => $cotizacion->load(['cliente', 'usuario', 'detalles']),
            'empresa' => $cotizacion->sucursal->empresa,
            'impresion' => Configuracion::impresion(),
        ]);
    }

    /** Lo necesario para cargarla en el carrito. No cambia su estado: eso pasa al cobrar. */
    public function cargar(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        $this->exigirVisible($request, $cotizacion);

        if (! $cotizacion->abierta()) {
            throw new OperacionDeVentaInvalida("{$cotizacion->numero()} está {$this->estado($cotizacion)}: ya no se puede vender.");
        }

        $cotizacion->load(['cliente', 'detalles']);

        return response()->json([
            'id' => $cotizacion->id,
            'numero' => $cotizacion->numero(),
            'total' => $cotizacion->total,
            'cliente' => $cotizacion->cliente ? ResumenCliente::de(collect([$cotizacion->cliente]))[0] : null,
            'lineas' => $cotizacion->detalles->map(fn (CotizacionDetalle $detalle): array => [
                'producto_id' => $detalle->producto_id,
                'presentacion_id' => $detalle->presentacion_id,
                'cantidad' => $detalle->cantidad,
                'descuento' => $detalle->descuento,
            ])->all(),
        ]);
    }

    public function anular(Request $request, Cotizacion $cotizacion, Auditor $auditor): RedirectResponse
    {
        $this->exigirVisible($request, $cotizacion);

        DB::transaction(function () use ($cotizacion, $request, $auditor): void {
            $bloqueada = Cotizacion::query()->lockForUpdate()->findOrFail($cotizacion->id);

            if ($bloqueada->estado !== EstadoCotizacion::Vigente) {
                throw new OperacionDeVentaInvalida("{$bloqueada->numero()} ya está {$this->estado($bloqueada)}.");
            }

            $bloqueada->update(['estado' => EstadoCotizacion::Anulada]);
            $auditor->registrar(AccionAuditada::CotizacionAnulada, $request->user(), $bloqueada, $bloqueada->numero());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$cotizacion->numero()} anulada."]);

        return back();
    }

    private function exigirVisible(Request $request, Cotizacion $cotizacion): void
    {
        abort_unless($this->activa->exigir($request->user())->id === $cotizacion->sucursal_id, 403);
    }

    private function estado(Cotizacion $cotizacion): string
    {
        return mb_strtolower($cotizacion->situacion()['etiqueta']);
    }

    /** @return array<string, mixed> */
    private function fila(Cotizacion $cotizacion): array
    {
        $situacion = $cotizacion->situacion();

        return [
            'id' => $cotizacion->id,
            'numero' => $cotizacion->numero(),
            'fecha' => $cotizacion->created_at->toIso8601String(),
            'vence_el' => $cotizacion->vence_el->toDateString(),
            'estado' => $situacion['clave'],
            'estado_nombre' => $situacion['etiqueta'],
            'cliente' => $cotizacion->cliente?->nombre,
            'celular' => Celular::internacional($cotizacion->cliente?->telefono),
            'usuario' => $cotizacion->usuario->name,
            'nota' => $cotizacion->nota,
            'total' => $cotizacion->total,
            'venta' => $cotizacion->venta?->id,
            'detalles' => $cotizacion->detalles->map(fn (CotizacionDetalle $detalle): array => $detalle->only(['id', 'descripcion', 'presentacion', 'cantidad', 'precio_unitario', 'descuento', 'total']))->all(),
        ];
    }
}
