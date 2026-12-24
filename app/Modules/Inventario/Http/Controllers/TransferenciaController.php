<?php

namespace App\Modules\Inventario\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Inventario\Actions\GestionarTransferencia;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Inventario\Models\TransferenciaDetalle;
use App\Support\Orden;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Envíos y recepciones de la sucursal activa. */
class TransferenciaController extends Controller
{
    public function __construct(
        private readonly SucursalActiva $activa,
        private readonly GestionarTransferencia $gestion,
    ) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());

        return Inertia::render('inventario/transferencias', [
            'destinos' => Sucursal::query()->where('activa', true)->whereKeyNot($sucursal->id)->orderBy('nombre')->get()
                ->map(fn (Sucursal $destino): array => ['valor' => (string) $destino->id, 'etiqueta' => $destino->nombre]),
            'transferencias' => Transferencia::query()
                ->with(['origen', 'destino', 'envia', 'detalles.producto.unidad', 'guias'])
                ->whereAny(['sucursal_origen_id', 'sucursal_destino_id'], $sucursal->id)
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['fecha' => 'id']))
                ->paginate(20)->withQueryString()
                ->through(fn (Transferencia $transferencia): array => [
                    ...$transferencia->only(['id', 'nota']),
                    'fecha' => $transferencia->created_at->toIso8601String(),
                    'cerrada' => $transferencia->cerrada_at?->toIso8601String(),
                    'origen' => $transferencia->origen->nombre,
                    'destino' => $transferencia->destino->nombre,
                    'estado' => $transferencia->estado->value,
                    'estado_nombre' => $transferencia->estado->etiqueta(),
                    'envia' => $transferencia->envia->name,
                    'saliente' => $transferencia->sucursal_origen_id === $sucursal->id,
                    // La última guía de remisión, si tiene.
                    'guia' => $transferencia->guias->sortByDesc('id')->map(fn (GuiaRemision $guia): array => [
                        'nombre' => $guia->nombre(),
                        'estado' => $guia->estado->value,
                        'estado_nombre' => $guia->estado->etiqueta(),
                    ])->first(),
                    'detalles' => $transferencia->detalles->map(fn (TransferenciaDetalle $detalle): array => [
                        ...$detalle->only(['id', 'cantidad_enviada', 'cantidad_recibida', 'motivo_diferencia']),
                        'producto' => $detalle->producto->nombre,
                        'unidad' => $detalle->producto->unidad->nombre,
                        'decimales' => $detalle->producto->unidad->permite_decimales,
                    ]),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            // Un traslado entre locales es de la misma empresa (mismo RUC).
            'destino_id' => ['required', 'integer', Rule::exists('sucursales', 'id')->where('activa', true)->where('empresa_id', $this->activa->exigir($request->user())->empresa_id)],
            'nota' => ['nullable', 'string', 'max:255'],
            'lineas' => ['required', 'array', 'max:100'],
            'lineas.*.producto_id' => ['required', 'integer', 'distinct', Rule::exists('productos', 'id')->where('activo', true)],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
        ], ['lineas.required' => 'Agrega al menos un producto.']);

        $this->gestion->enviar(
            $request->user(),
            $this->activa->exigir($request->user(), (int) $datos['sucursal_id']),
            Sucursal::query()->findOrFail((int) $datos['destino_id']),
            array_map(strval(...), array_column($datos['lineas'], 'cantidad', 'producto_id')),
            $datos['nota'] ?? null,
        );

        return $this->listo('Transferencia enviada.');
    }

    public function recibir(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $this->exigirSucursal($request, $transferencia->sucursal_destino_id);

        $datos = $request->validate([
            'detalles' => ['required', 'array'],
            'detalles.*.id' => ['required', 'integer', 'distinct'],
            'detalles.*.cantidad' => ['required', 'decimal:0,3', 'min:0', 'max:9999999'],
            'detalles.*.motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $recibido = [];

        foreach ($datos['detalles'] as $detalle) {
            $recibido[(int) $detalle['id']] = ['cantidad' => (string) $detalle['cantidad'], 'motivo' => $detalle['motivo'] ?? null];
        }

        $this->gestion->recibir($request->user(), $transferencia, $recibido);

        return $this->listo('Transferencia recibida.');
    }

    public function anular(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $this->exigirSucursal($request, $transferencia->sucursal_origen_id);

        $this->gestion->anular($request->user(), $transferencia);

        return $this->listo('Transferencia anulada. El stock volvió a tu sucursal.');
    }

    /** Solo recibe quien trabaja en el destino, y solo anula quien trabaja en el origen. */
    private function exigirSucursal(Request $request, int $sucursal): void
    {
        abort_unless($this->activa->exigir($request->user())->id === $sucursal, 403);
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back(fallback: route('transferencias.index'));
    }
}
