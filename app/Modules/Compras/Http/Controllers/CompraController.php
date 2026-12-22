<?php

namespace App\Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Compras\Actions\AnularCompra;
use App\Modules\Compras\Actions\PagarCompra;
use App\Modules\Compras\Actions\RegistrarCompra;
use App\Modules\Compras\Actions\ValidarCompraSunat;
use App\Modules\Compras\Enums\ComprobanteCompra;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Compras\Http\Requests\RegistrarCompraRequest;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Models\CompraDetalle;
use App\Modules\Compras\Models\PagoProveedor;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Services\ReglasDePago;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Proveedor;
use App\Support\Dinero;
use App\Support\Opciones;
use App\Support\Orden;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Compras y deudas con proveedores de la sucursal activa. */
class CompraController extends Controller
{
    private const array FILTROS = ['todas', 'por-pagar', 'vencidas', 'anuladas'];

    public function __construct(private readonly SucursalActiva $activa, private readonly CajaService $cajas) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $buscar = $request->string('buscar')->trim()->toString();
        $filtro = $request->string('filtro')->toString();
        $filtro = in_array($filtro, self::FILTROS, true) ? $filtro : 'todas';
        $hoy = today()->toDateString();

        $deuda = Compra::query()->where('sucursal_id', $sucursal->id)->where('saldo', '>', 0);

        return Inertia::render('compras/index', [
            'filtros' => ['buscar' => $buscar, 'filtro' => $filtro],
            'resumen' => [
                'deuda' => (string) Dinero::de((string) (clone $deuda)->sum('saldo')),
                'vencido' => (string) Dinero::de((string) (clone $deuda)->where('vence_el', '<', $hoy)->sum('saldo')),
            ],
            'compras' => Compra::query()
                ->with(['proveedor', 'usuario', 'detalles.producto.unidad', 'pagos.metodo', 'pagos.usuario', 'pagos.sesion.caja'])
                ->where('sucursal_id', $sucursal->id)
                ->when($buscar !== '', fn ($consulta) => $consulta->where(fn ($grupo) => $grupo
                    ->whereHas('proveedor', fn ($proveedor) => $proveedor->buscar($buscar))
                    ->orWhere('numero', ltrim($buscar, '0'))))
                ->when($filtro === 'por-pagar', fn ($consulta) => $consulta->where('saldo', '>', 0))
                ->when($filtro === 'vencidas', fn ($consulta) => $consulta->where('saldo', '>', 0)->where('vence_el', '<', $hoy))
                ->when($filtro === 'anuladas', fn ($consulta) => $consulta->whereNull('vigente'))
                ->latest('fecha')->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['documento' => 'fecha', 'total' => 'total', 'saldo' => 'saldo']))
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Compra $compra): array => $this->fila($compra, $hoy)),
            'opciones' => [
                'proveedores' => Proveedor::query()->where('activo', true)->orderBy('nombre')->get()
                    ->map(fn (Proveedor $proveedor): array => [
                        'valor' => (string) $proveedor->id,
                        'etiqueta' => $proveedor->nombre.($proveedor->num_doc ? " · {$proveedor->num_doc}" : ''),
                    ]),
                'documentos' => Opciones::de(TipoDocumento::class),
                'comprobantes' => Opciones::de(ComprobanteCompra::class),
                'condiciones' => Opciones::de(CondicionPago::class),
                'tasas' => config()->array('bodega.igv_tasas'),
                'metodos' => MetodoPago::query()->where('activo', true)->orderBy('id')->get()
                    ->map(fn (MetodoPago $metodo): array => [
                        ...$metodo->only(['id', 'nombre', 'requiere_referencia']),
                        'efectivo' => $metodo->tipo === TipoMetodoPago::Efectivo,
                    ]),
                'caja' => $this->cajas->abierta($request->user(), $sucursal)?->caja->nombre,
                'nuevoRus' => $sucursal->empresa->regimen === Regimen::NuevoRus,
                'hoy' => $hoy,
            ],
        ]);
    }

    public function store(RegistrarCompraRequest $request, RegistrarCompra $accion): RedirectResponse
    {
        $sucursal = $this->activa->exigir($request->user(), $request->integer('sucursal_id'));

        $accion->ejecutar($request->user(), $sucursal, $request->cabecera($sucursal), $request->lineas(), $request->pago($this->cajas, $sucursal));

        return $this->listo('Compra registrada. El stock ya está actualizado.');
    }

    /** Consulta en SUNAT el comprobante del proveedor. */
    public function validarSunat(Request $request, Compra $compra, ValidarCompraSunat $accion): JsonResponse
    {
        $this->exigirPropia($request, $compra);

        return response()->json(['sunat' => $accion->ejecutar($compra)->validacionSunat()]);
    }

    public function anular(Request $request, Compra $compra, AnularCompra $accion): RedirectResponse
    {
        $this->exigirPropia($request, $compra);
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:255']])['motivo'];

        $accion->ejecutar($request->user(), $compra, $motivo);

        return $this->listo('Compra anulada. La mercadería salió del stock.');
    }

    public function pagar(Request $request, Compra $compra, PagarCompra $accion): RedirectResponse
    {
        $this->exigirPropia($request, $compra);
        $datos = $request->validate([
            'monto' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999999'],
            ...ReglasDePago::reglas($request),
            'desde_caja' => ['boolean'],
        ]);

        $accion->pagar(
            $request->user(),
            $compra,
            Dinero::de((string) $datos['monto']),
            MetodoPago::query()->findOrFail($request->integer('metodo_pago_id')),
            $datos['referencia'] ?? null,
            $request->boolean('desde_caja') ? $this->cajas->exigir($request->user(), $compra->sucursal) : null,
        );

        return $this->listo('Pago registrado.');
    }

    public function anularPago(Request $request, PagoProveedor $pago, PagarCompra $accion): RedirectResponse
    {
        $this->exigirPropia($request, $pago->compra);

        if ($pago->compra->condicion === CondicionPago::Contado) {
            abort(404);
        }

        $accion->anular($request->user(), $pago);

        return $this->listo('Pago anulado.');
    }

    private function exigirPropia(Request $request, Compra $compra): void
    {
        abort_unless($this->activa->exigir($request->user())->id === $compra->sucursal_id, 403);
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back(fallback: route('compras.index'));
    }

    /** @return array<string, mixed> */
    private function fila(Compra $compra, string $hoy): array
    {
        return [
            ...$compra->only(['id', 'subtotal', 'impuestos', 'total', 'saldo', 'credito_fiscal', 'motivo_anulacion']),
            'documento' => $compra->documento(),
            'proveedor' => $compra->proveedor->nombre,
            'usuario' => $compra->usuario->name,
            'fecha' => $compra->fecha->toDateString(),
            'vence_el' => $compra->vence_el?->toDateString(),
            'credito' => $compra->condicion === CondicionPago::Credito,
            'sunat' => $compra->validacionSunat(),
            // Nulo si se puede consultar en SUNAT.
            'sin_validar' => $compra->motivoParaNoValidar(),
            'estado' => match (true) {
                ! $compra->vigente => 'anulada',
                Dinero::de($compra->saldo)->esCero() => 'pagada',
                $compra->vence_el !== null && $compra->vence_el->toDateString() < $hoy => 'vencida',
                default => 'pendiente',
            },
            'detalles' => $compra->detalles->map(fn (CompraDetalle $detalle): array => [
                ...$detalle->only(['id', 'presentacion', 'cantidad', 'importe', 'costo_unitario', 'lote']),
                'vence_el' => $detalle->vence_el?->toDateString(),
                'producto' => $detalle->producto->nombre,
                'unidad' => $detalle->producto->unidad->nombre,
                'unidades' => (string) $detalle->unidades(),
            ]),
            'pagos' => $compra->pagos->map(fn (PagoProveedor $pago): array => [
                ...$pago->only(['id', 'monto', 'referencia']),
                'metodo' => $pago->metodo->nombre,
                'caja' => $pago->sesion?->caja->nombre,
                'usuario' => $pago->usuario->name,
                'fecha' => $pago->created_at->toIso8601String(),
                'anulado' => $pago->anulado_at !== null,
            ]),
        ];
    }
}
