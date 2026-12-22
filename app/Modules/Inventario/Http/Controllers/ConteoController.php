<?php

namespace App\Modules\Inventario\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Inventario\Actions\GestionarConteo;
use App\Modules\Inventario\Models\Conteo;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\Cantidad;
use App\Support\Dinero;
use App\Support\Orden;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ConteoController extends Controller
{
    private const array VISTAS = ['todos', 'sin_contar', 'contados', 'diferencias'];

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());

        return Inertia::render('inventario/conteos', [
            'conteos' => Conteo::query()
                ->with(['categoria.padre', 'usuario'])
                ->withCount('detalles')
                ->where('sucursal_id', $sucursal->id)
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['conteo' => 'id', 'contados' => 'detalles_count']))
                ->paginate(20)->withQueryString()
                ->through(fn (Conteo $conteo): array => [
                    'id' => $conteo->id,
                    'nombre' => $conteo->nombre(),
                    'alcance' => $conteo->alcance(),
                    'estado' => $conteo->estado->value,
                    'estado_nombre' => $conteo->estado->etiqueta(),
                    'usuario' => $conteo->usuario->name,
                    'fecha' => $conteo->created_at->toIso8601String(),
                    'contados' => $conteo->detalles_count,
                ]),
            'categorias' => Categoria::query()->with('padre')->where('activo', true)->get()
                ->map(fn (Categoria $fila): array => ['valor' => (string) $fila->id, 'etiqueta' => $fila->nombreCompleto()])
                ->sortBy('etiqueta')->values(),
            'sucursal' => $sucursal->nombre,
        ]);
    }

    public function store(Request $request, GestionarConteo $accion): RedirectResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
            'nota' => ['nullable', 'string', 'max:255'],
        ]);
        $sucursal = $this->activa->exigir($request->user(), (int) $datos['sucursal_id']);
        $conteo = $accion->abrir($request->user(), $sucursal, $datos['categoria_id'] ?? null, $datos['nota'] ?? null);

        return to_route('conteos.show', $conteo);
    }

    public function show(Request $request, Conteo $conteo): Response
    {
        $this->exigirPropio($request, $conteo);
        $verCostos = $request->user()->can(Permiso::CostosVer->value);
        $buscar = $request->string('buscar')->trim()->toString();
        $vista = in_array($request->query('ver'), self::VISTAS, true) ? (string) $request->query('ver') : 'todos';

        $consulta = $conteo->productos()->leftJoin('conteo_detalles AS cd', fn (JoinClause $union) => $union
            ->on('cd.producto_id', 'productos.id')
            ->where('cd.conteo_id', $conteo->id));
        $resumen = (clone $consulta)->toBase()->selectRaw('COUNT(*) AS total, COUNT(cd.id) AS contados,
            COALESCE(SUM(cd.contada <> cd.esperada), 0) AS diferencias,
            COALESCE(SUM(LEAST(cd.contada - cd.esperada, 0) * COALESCE(existencias.costo_promedio, 0)), 0) AS faltante,
            COALESCE(SUM(GREATEST(cd.contada - cd.esperada, 0) * COALESCE(existencias.costo_promedio, 0)), 0) AS sobrante')->first();

        return Inertia::render('inventario/conteo', [
            'conteo' => [
                'id' => $conteo->id,
                'nombre' => $conteo->nombre(),
                'alcance' => $conteo->alcance(),
                'estado' => $conteo->estado->value,
                'estado_nombre' => $conteo->estado->etiqueta(),
                'sucursal_id' => $conteo->sucursal_id,
                'nota' => $conteo->nota,
                'fecha' => $conteo->created_at->toIso8601String(),
                'usuario' => $conteo->usuario->name,
                'cierra' => $conteo->cierra?->name,
                'cerrado' => $conteo->cerrado_at?->toIso8601String(),
            ],
            'filtros' => ['buscar' => $buscar, 'ver' => $vista],
            'resumen' => [
                'total' => (int) ($resumen->total ?? 0),
                'contados' => (int) ($resumen->contados ?? 0),
                'diferencias' => (int) ($resumen->diferencias ?? 0),
                'faltante' => $verCostos ? (string) Dinero::redondear((string) ($resumen->faltante ?? 0)) : null,
                'sobrante' => $verCostos ? (string) Dinero::redondear((string) ($resumen->sobrante ?? 0)) : null,
            ],
            'productos' => $consulta
                ->buscar($buscar)
                ->when($vista === 'sin_contar', fn ($filtro) => $filtro->whereNull('cd.id'))
                ->when($vista === 'contados', fn ($filtro) => $filtro->whereNotNull('cd.id'))
                ->when($vista === 'diferencias', fn ($filtro) => $filtro->whereColumn('cd.contada', '<>', 'cd.esperada'))
                ->with('unidad')
                ->select('productos.*', 'existencias.cantidad AS stock', 'cd.contada', 'cd.esperada')
                ->orderBy('productos.nombre')->orderBy('productos.id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['producto' => 'productos.nombre', 'diferencia' => DB::raw('cd.contada - cd.esperada')]))
                ->paginate(50)
                ->withQueryString()
                ->through(fn (Producto $producto): array => $this->fila($producto)),
        ]);
    }

    public function anotar(Request $request, Conteo $conteo, GestionarConteo $accion): JsonResponse
    {
        $this->exigirPropio($request, $conteo);
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'contada' => ['nullable', 'decimal:0,3', 'min:0', 'max:9999999'],
        ]);
        $producto = Producto::query()->with('unidad')->whereKey($request->integer('producto_id'))->firstOrFail();
        $detalle = $accion->anotar($request->user(), $conteo, $producto, isset($datos['contada']) ? Cantidad::de((string) $datos['contada']) : null);

        return response()->json([
            'contada' => $detalle?->contada,
            'esperada' => $detalle?->esperada,
            'diferencia' => $detalle === null ? null : (string) $detalle->diferencia(),
        ]);
    }

    public function aplicar(Request $request, Conteo $conteo, GestionarConteo $accion): RedirectResponse
    {
        $this->exigirPropio($request, $conteo);
        $ajustes = $accion->aplicar($request->user(), $conteo);

        Inertia::flash('toast', ['type' => 'success', 'message' => $ajustes === 0
            ? 'Conteo aplicado. Todo coincidía: no hubo ajustes.'
            : "Conteo aplicado. Se ajustaron {$ajustes} productos."]);

        return back();
    }

    public function cancelar(Request $request, Conteo $conteo, GestionarConteo $accion): RedirectResponse
    {
        $this->exigirPropio($request, $conteo);
        $accion->cancelar($request->user(), $conteo);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conteo cancelado. El stock no cambió.']);

        return to_route('conteos.index');
    }

    /** Un conteo se ve y se trabaja desde su propia sucursal. */
    private function exigirPropio(Request $request, Conteo $conteo): void
    {
        abort_unless($this->activa->exigir($request->user())->id === $conteo->sucursal_id, 404);
    }

    /** @return array<string, mixed> */
    private function fila(Producto $producto): array
    {
        $contada = $producto->getAttribute('contada');
        $esperada = $producto->getAttribute('esperada');

        return [
            ...$producto->only(['id', 'codigo_interno', 'nombre']),
            'unidad' => $producto->unidad->nombre,
            'decimales' => $producto->unidad->permite_decimales,
            'stock' => (string) Cantidad::de((string) ($producto->getAttribute('stock') ?? '0')),
            'contada' => $contada === null ? null : (string) Cantidad::de((string) $contada),
            'esperada' => $esperada === null ? null : (string) Cantidad::de((string) $esperada),
            'diferencia' => $contada === null ? null : (string) Cantidad::de((string) $contada)->restar(Cantidad::de((string) $esperada)),
        ];
    }
}
