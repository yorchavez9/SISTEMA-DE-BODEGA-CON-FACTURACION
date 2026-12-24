<?php

namespace App\Modules\Catalogo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Actions\GuardarProducto;
use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Http\Requests\GuardarProductoRequest;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Marca;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Ventas\Support\Detraccion;
use App\Support\Opciones;
use App\Support\Orden;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductoController extends Controller
{
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $categoria = $request->integer('categoria');
        $estado = $request->string('estado')->toString() === 'inactivos' ? 'inactivos' : 'activos';

        return Inertia::render('catalogo/productos', [
            'filtros' => ['buscar' => $buscar, 'categoria' => (string) $categoria, 'estado' => $estado],
            'productos' => Producto::query()
                ->with(['categoria.padre', 'marca', 'unidad', 'codigos', 'presentaciones', 'escalas'])
                ->withCount('preciosSucursal')
                ->buscar($buscar)
                ->when($categoria > 0, fn ($consulta) => $consulta->whereIn('categoria_id', Categoria::query()
                    ->where('id', $categoria)->orWhere('parent_id', $categoria)->select('id')))
                ->where('activo', $estado === 'activos')
                ->orderBy('nombre')->orderBy('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['nombre' => 'nombre', 'precio' => 'precio_venta']))
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Producto $producto): array => [
                    ...$producto->only(['id', 'codigo_interno', 'nombre', 'categoria_id', 'unidad_id', 'afecto_icbper', 'detraccion_codigo', 'detraccion_porcentaje', 'precio_venta', 'es_servicio', 'controla_vencimiento', 'activo']),
                    'tip_afe_igv' => $producto->tip_afe_igv->value,
                    'imagen' => $producto->urlImagen(),
                    'categoria' => $producto->categoria?->nombreCompleto(),
                    'marca' => $producto->marca?->nombre,
                    'unidad' => $producto->unidad->nombre,
                    'codigos' => $producto->codigos->whereNull('presentacion_id')->pluck('codigo')->values(),
                    'escalas' => $producto->escalas->map->only(['desde', 'precio'])->values(),
                    // Cuántos precios propios de sucursal tiene: se avisa junto al precio.
                    'precios_sucursal' => $producto->precios_sucursal_count,
                    'presentaciones' => $producto->presentaciones->map(fn (Presentacion $presentacion): array => [
                        ...$presentacion->only(['id', 'nombre', 'unidad_id', 'factor', 'precio_venta']),
                        'codigo' => $producto->codigos->firstWhere('presentacion_id', $presentacion->id)?->codigo,
                    ])->values(),
                ]),
            'categorias' => Categoria::query()->with('padre')->where('activo', true)->get()
                ->map(fn (Categoria $fila): array => ['valor' => (string) $fila->id, 'etiqueta' => $fila->nombreCompleto()])
                ->sortBy('etiqueta')->values(),
            'marcas' => Marca::query()->orderBy('nombre')->pluck('nombre'),
            'unidades' => UnidadMedida::query()->orderBy('id')->get()
                ->map(fn (UnidadMedida $unidad): array => ['valor' => (string) $unidad->id, 'etiqueta' => "{$unidad->nombre} ({$unidad->codigo_sunat})"]),
            'afectaciones' => Opciones::de(AfectacionIgv::class),
            'detracciones' => collect(Detraccion::CATALOGO)->map(fn (array $bien, string $codigo): array => [
                'valor' => $codigo, 'etiqueta' => "{$codigo} · {$bien[0]}", 'porcentaje' => $bien[1],
            ])->values(),
            // Con una sola sucursal no hay precios por sucursal que poner.
            'variasSucursales' => Sucursal::query()->where('activa', true)->count() > 1,
        ]);
    }

    public function store(GuardarProductoRequest $request, GuardarProducto $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto creado.']);

        return back(fallback: route('productos.index'));
    }

    public function update(GuardarProductoRequest $request, Producto $producto, GuardarProducto $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->validated(), $producto);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto actualizado.']);

        return back(fallback: route('productos.index'));
    }

    /** Productos con stock, para los buscadores de los formularios. */
    public function buscar(Request $request, SucursalActiva $activa): JsonResponse
    {
        $texto = $request->string('texto')->trim()->toString();
        $sucursal = $activa->exigir($request->user());

        return response()->json($texto === '' ? [] : Producto::query()
            ->with([
                'unidad',
                'presentaciones',
                'codigos' => fn ($codigos) => $codigos->where('codigo', $texto),
                'existencias' => fn ($existencias) => $existencias->where('sucursal_id', $sucursal->id),
            ])
            ->buscar($texto)
            ->where('activo', true)
            ->where('es_servicio', false)
            ->orderBy('nombre')
            ->limit(10)
            ->get()
            ->map(fn (Producto $producto): array => [
                ...$producto->only(['id', 'codigo_interno', 'nombre']),
                'unidad' => $producto->unidad->nombre,
                'decimales' => $producto->unidad->permite_decimales,
                'disponible' => $producto->existencias->first()->cantidad ?? '0.000',
                'gravado' => $producto->tip_afe_igv === AfectacionIgv::Gravado,
                'controla_vencimiento' => $producto->controla_vencimiento,
                'presentaciones' => $producto->presentaciones->map(fn (Presentacion $presentacion): array => $presentacion->only(['id', 'nombre', 'factor'])),
                // Si se escaneó el código de la caja, el formulario elige la caja.
                'presentacion_id' => $producto->codigos->first()?->presentacion_id,
            ]));
    }
}
