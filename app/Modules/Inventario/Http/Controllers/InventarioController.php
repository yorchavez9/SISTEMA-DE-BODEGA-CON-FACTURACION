<?php

namespace App\Modules\Inventario\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\Cantidad;
use App\Support\Dinero;
use App\Support\Orden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Stock de la sucursal activa. */
class InventarioController extends Controller
{
    private const string BAJO = 'existencias.cantidad > 0 AND existencias.cantidad <= existencias.stock_minimo';

    private const string AGOTADO = 'COALESCE(existencias.cantidad, 0) = 0';

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $verCostos = $request->user()->can(Permiso::CostosVer->value);
        $buscar = $request->string('buscar')->trim()->toString();
        $filtro = $request->string('stock')->toString();
        $filtro = in_array($filtro, ['bajo', 'agotado'], true) ? $filtro : 'todos';

        // Un producto desactivado sigue a la vista mientras le quede stock.
        $consulta = Producto::query()
            ->leftJoin('existencias', fn ($union) => $union
                ->on('existencias.producto_id', 'productos.id')
                ->where('existencias.sucursal_id', $sucursal->id))
            ->where('productos.es_servicio', false)
            ->where(fn (Builder $grupo) => $grupo->where('productos.activo', true)->orWhere('existencias.cantidad', '>', 0));

        $resumen = (clone $consulta)->toBase()
            ->selectRaw('COALESCE(SUM('.self::BAJO.'), 0) AS bajos, COALESCE(SUM('.self::AGOTADO.'), 0) AS agotados, COALESCE(SUM(existencias.cantidad * existencias.costo_promedio), 0) AS valor')
            ->first();

        return Inertia::render('inventario/existencias', [
            'filtros' => ['buscar' => $buscar, 'stock' => $filtro],
            'resumen' => [
                'bajos' => (int) ($resumen->bajos ?? 0),
                'agotados' => (int) ($resumen->agotados ?? 0),
                'valor' => $verCostos ? (string) Dinero::redondear((string) ($resumen->valor ?? 0)) : null,
            ],
            'existencias' => $consulta
                ->buscar($buscar)
                ->when($filtro === 'bajo', fn ($consulta) => $consulta->whereRaw(self::BAJO))
                ->when($filtro === 'agotado', fn ($consulta) => $consulta->whereRaw(self::AGOTADO))
                ->with(['unidad', 'existencias' => fn ($existencias) => $existencias->where('sucursal_id', $sucursal->id)])
                ->select('productos.*')
                ->orderBy('productos.nombre')->orderBy('productos.id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, [
                    'producto' => 'productos.nombre',
                    'cantidad' => 'existencias.cantidad',
                    'minimo' => 'existencias.stock_minimo',
                    // Ordenar por costo revelaría cuál cuesta más: solo con permiso.
                    ...$verCostos ? ['costo' => 'existencias.costo_promedio', 'valor' => DB::raw('existencias.cantidad * existencias.costo_promedio')] : [],
                ]))
                ->paginate(20)
                ->withQueryString()
                ->through(function (Producto $producto) use ($verCostos): array {
                    $existencia = $producto->existencias->first();
                    $cantidad = Cantidad::de($existencia->cantidad ?? 0);
                    $minimo = Cantidad::de($existencia->stock_minimo ?? 0);
                    $costo = $existencia->costo_promedio ?? '0.000000';

                    return [
                        ...$producto->only(['id', 'codigo_interno', 'nombre', 'activo']),
                        'unidad' => $producto->unidad->nombre,
                        'decimales' => $producto->unidad->permite_decimales,
                        'controla_vencimiento' => $producto->controla_vencimiento,
                        'cantidad' => (string) $cantidad,
                        'stock_minimo' => (string) $minimo,
                        'stock_maximo' => $existencia?->stock_maximo,
                        'nivel' => match (true) {
                            $cantidad->esCero() => 'agotado',
                            ! $cantidad->esMayorQue($minimo) => 'bajo',
                            default => 'normal',
                        },
                        'costo' => $verCostos ? $costo : null,
                        'valor' => $verCostos ? (string) $cantidad->importe($costo) : null,
                    ];
                }),
        ]);
    }

    public function kardex(Request $request, Producto $producto): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $verCostos = $request->user()->can(Permiso::CostosVer->value);

        return Inertia::render('inventario/kardex', [
            'producto' => [...$producto->only(['id', 'codigo_interno', 'nombre']), 'unidad' => $producto->unidad->nombre],
            'sucursal' => $sucursal->nombre,
            'verCostos' => $verCostos,
            'movimientos' => MovimientoStock::query()
                ->with('usuario')
                ->where('producto_id', $producto->id)
                ->where('sucursal_id', $sucursal->id)
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['fecha' => 'id', 'cantidad' => 'cantidad']))
                ->paginate(30)->withQueryString()
                ->through(fn (MovimientoStock $movimiento): array => [
                    ...$movimiento->only(['id', 'cantidad', 'saldo_cantidad', 'motivo']),
                    'fecha' => $movimiento->created_at->toIso8601String(),
                    'tipo' => $movimiento->tipo->etiqueta(),
                    'usuario' => $movimiento->usuario->name,
                    'costo_unitario' => $verCostos ? $movimiento->costo_unitario : null,
                    'saldo_costo' => $verCostos ? $movimiento->saldo_costo : null,
                ]),
        ]);
    }

    public function mover(Request $request, Producto $producto, RegistrarMovimiento $accion): RedirectResponse
    {
        $tipo = $request->validate(['tipo' => ['required', Rule::in(['entrada', 'salida', 'ajuste'])]])['tipo'];

        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            'cantidad' => ['required', 'decimal:0,3', 'max:9999999', $tipo === 'ajuste' ? 'min:0' : 'gt:0'],
            'costo' => [Rule::requiredIf($tipo === 'entrada'), 'nullable', 'decimal:0,6', 'min:0', 'max:999999'],
            'esperada' => [Rule::requiredIf($tipo === 'ajuste'), 'nullable', 'decimal:0,3'],
            'motivo' => ['required', 'string', 'max:255'],
            'vence_el' => $tipo === 'entrada' ? ['nullable', 'date_format:Y-m-d', 'after:today', 'before:+30 years'] : ['exclude'],
            'lote' => $tipo === 'entrada' ? ['nullable', 'string', 'max:30'] : ['exclude'],
        ], ['vence_el.after' => 'Esa fecha ya pasó: lo vencido no entra al stock.', 'vence_el.before' => 'Revisa la fecha de vencimiento.']);

        if ($tipo === 'entrada' && $producto->controla_vencimiento && blank($datos['vence_el'] ?? null)) {
            throw ValidationException::withMessages(['vence_el' => "Indica cuándo vence {$producto->nombre}."]);
        }

        $usuario = $request->user();
        $sucursal = $this->activa->exigir($usuario, (int) $datos['sucursal_id']);
        $cantidad = Cantidad::de((string) $datos['cantidad']);

        match ($tipo) {
            'entrada' => $accion->entrada($usuario, $sucursal, $producto, $cantidad, (string) $datos['costo'], $datos['motivo'], $datos['vence_el'] ?? null, filled($datos['lote'] ?? null) ? mb_strtoupper(trim($datos['lote'])) : null),
            'salida' => $accion->salida($usuario, $sucursal, $producto, $cantidad, $datos['motivo']),
            default => $accion->ajuste($usuario, $sucursal, $producto, $cantidad, Cantidad::de((string) $datos['esperada']), $datos['motivo']),
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock actualizado.']);

        return back(fallback: route('inventario.index'));
    }

    public function limites(Request $request, Producto $producto): RedirectResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            'stock_minimo' => ['required', 'decimal:0,3', 'min:0', 'max:9999999'],
            'stock_maximo' => ['nullable', 'decimal:0,3', 'gt:0', 'gte:stock_minimo', 'max:9999999'],
        ], ['stock_maximo.gte' => 'El máximo no puede ser menor que el mínimo.']);

        if ($producto->es_servicio) {
            throw new OperacionDeInventarioInvalida("{$producto->nombre} es un servicio y no lleva stock.");
        }

        $sucursal = $this->activa->exigir($request->user(), (int) $datos['sucursal_id']);

        DB::table('existencias')->upsert([[
            'producto_id' => $producto->id,
            'sucursal_id' => $sucursal->id,
            'stock_minimo' => $datos['stock_minimo'],
            'stock_maximo' => $datos['stock_maximo'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['producto_id', 'sucursal_id'], ['stock_minimo', 'stock_maximo', 'updated_at']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Límites guardados.']);

        return back(fallback: route('inventario.index'));
    }
}
