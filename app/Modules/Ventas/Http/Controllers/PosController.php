<?php

namespace App\Modules\Ventas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Services\Emision;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Modules\Ventas\Models\VentaEnEspera;
use App\Modules\Ventas\Services\ResumenCliente;
use App\Support\Opciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pantalla de venta y las consultas que hace mientras se atiende. */
class PosController extends Controller
{
    private const int PRODUCTOS = 24;

    private const int DIAS_MAS_VENDIDOS = 30;

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request, CajaService $cajas, Emision $emision): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $empresa = Empresa::actual();
        $sesion = $cajas->abierta($request->user(), $sucursal);
        $documentos = array_values(array_filter(
            Opciones::de(DocumentoVenta::class),
            fn (array $opcion): bool => $opcion['valor'] === DocumentoVenta::Nota->value || (
                $emision->disponible($sucursal, TipoComprobante::from((string) $opcion['valor']))
                && ($empresa->regimen !== Regimen::NuevoRus || $opcion['valor'] !== DocumentoVenta::Factura->value)
            ),
        ));

        return Inertia::render('ventas/pos', [
            'sucursal' => $sucursal->only(['id', 'nombre']),
            'caja' => $sesion?->caja->nombre,
            'cajas' => $sesion !== null ? [] : $cajas->disponibles($sucursal),
            'sin_regimen' => $empresa->regimen === null,
            'categorias' => Categoria::query()->whereNull('parent_id')->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'metodos' => MetodoPago::query()->where('activo', true)->orderBy('id')->get()
                ->map(fn (MetodoPago $metodo): array => [
                    ...$metodo->only(['id', 'nombre', 'requiere_referencia']),
                    'efectivo' => $metodo->tipo->value === 'efectivo',
                ]),
            'documentos' => $documentos,
            'modos_envio' => Opciones::de(ModoEnvioBoletas::class),
            'tipos_doc' => Opciones::de(TipoDocumento::class),
            'preferencias' => [
                'documento' => in_array(DocumentoVenta::Boleta->value, array_column($documentos, 'valor'), true) ? DocumentoVenta::Boleta->value : DocumentoVenta::Nota->value,
                'modo_envio' => $empresa->modo_envio_boletas->value,
                'descuento_maximo' => Configuracion::descuentoMaximo(),
                'moneda_minima' => config()->string('bodega.moneda_minima'),
                'imprimir' => Configuracion::impresion()['automatica'],
                'vence_el' => today()->addDays(config()->integer('bodega.dias_fiado'))->toDateString(),
                'hoy' => today()->toDateString(),
            ],
            'esperas' => VentaEnEspera::query()->with(['cliente', 'usuario'])->where('sucursal_id', $sucursal->id)->oldest('id')->get()
                ->map(fn (VentaEnEspera $espera): array => [
                    ...$espera->only(['id', 'nota']),
                    'cliente' => $espera->cliente?->nombre,
                    'usuario' => $espera->usuario->name,
                    'productos' => count($espera->lineas),
                    'fecha' => $espera->created_at->toIso8601String(),
                ]),
        ]);
    }

    /** Por texto o código, por categoría o por ID. Sin filtros, los más vendidos. */
    public function productos(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'texto' => ['nullable', 'string', 'max:200'],
            'categoria' => ['nullable', 'integer'],
            'ids' => ['nullable', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);
        $sucursal = $this->activa->exigir($request->user());
        $texto = trim($datos['texto'] ?? '');
        $porId = isset($datos['ids']);

        $productos = Producto::query()
            ->select('productos.*')
            ->with([
                'unidad',
                'presentaciones',
                'escalas',
                'codigos' => fn ($codigos) => $codigos->where('codigo', $texto),
                'existencias',
            ])
            ->where('activo', true)
            ->when($porId, fn ($consulta) => $consulta->whereIn('productos.id', $datos['ids'] ?? []))
            ->when(! $porId, fn ($consulta) => $consulta
                ->buscar($texto)
                ->when($datos['categoria'] ?? null, fn ($grupo, $categoria) => $grupo->whereIn(
                    'categoria_id',
                    Categoria::query()->select('id')->where('id', $categoria)->orWhere('parent_id', $categoria),
                ))
                // Se cuenta una vez para todos: por producto tardaba segundos con mucho historial.
                ->when($texto === '', fn ($grupo) => $grupo->leftJoinSub(VentaDetalle::query()
                    ->selectRaw('venta_detalles.producto_id, count(*) as veces')
                    ->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
                    ->where('ventas.sucursal_id', $sucursal->id)
                    ->where('ventas.created_at', '>=', now()->subDays(self::DIAS_MAS_VENDIDOS))
                    ->groupBy('venta_detalles.producto_id'), 'vendidos', 'vendidos.producto_id', '=', 'productos.id')
                    ->orderByDesc('vendidos.veces'))
                ->limit(self::PRODUCTOS))
            ->orderBy('nombre')
            ->get();
        $sucursales = Sucursal::query()->where('activa', true)->pluck('nombre', 'id');

        return response()->json($productos->map(fn (Producto $producto): array => [
            ...$producto->only(['id', 'codigo_interno', 'nombre', 'es_servicio']),
            'unidad' => $producto->unidad->nombre,
            'decimales' => $producto->unidad->permite_decimales,
            'precio' => $producto->precio_venta,
            'escalas' => $producto->escalas->map->only(['desde', 'precio'])->values(),
            'disponible' => $producto->existencias->firstWhere('sucursal_id', $sucursal->id)->cantidad ?? '0.000',
            'otras' => $producto->existencias
                ->filter(fn ($existencia): bool => $existencia->sucursal_id !== $sucursal->id && (float) $existencia->cantidad > 0 && $sucursales->has($existencia->sucursal_id))
                ->map(fn ($existencia): array => ['sucursal' => $sucursales[$existencia->sucursal_id], 'cantidad' => $existencia->cantidad])
                ->values(),
            'presentaciones' => $producto->presentaciones->map(fn (Presentacion $presentacion): array => [
                ...$presentacion->only(['id', 'nombre', 'factor']),
                'precio' => $presentacion->precio_venta,
            ]),
            // Código escaneado: se agrega sin preguntar, en su presentación.
            'exacto' => $texto !== '' && ($producto->codigos->isNotEmpty() || strcasecmp((string) $producto->codigo_interno, $texto) === 0),
            'presentacion_id' => $producto->codigos->first()?->presentacion_id,
        ]));
    }

    public function clientes(Request $request): JsonResponse
    {
        $texto = $request->string('texto')->trim()->toString();

        return response()->json(ResumenCliente::de(
            Cliente::query()->buscar($texto)->where('activo', true)
                ->when($request->filled('id'), fn ($consulta) => $consulta->whereKey($request->integer('id')))->orderBy('nombre')->limit(20)->get(),
        ));
    }

    public function guardarEspera(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer'],
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')],
            'nota' => ['nullable', 'string', 'max:100'],
            'lineas' => ['required', 'array', 'list', 'max:200'],
            'lineas.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'lineas.*.presentacion_id' => ['nullable', 'integer'],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lineas.*.descuento' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
        ]);
        $sucursal = $this->activa->exigir($request->user(), (int) $datos['sucursal_id']);

        $espera = VentaEnEspera::query()->create([...$datos, 'sucursal_id' => $sucursal->id, 'user_id' => $request->user()->id]);

        return response()->json(['id' => $espera->id]);
    }

    /** Entrega el carrito y lo retira de la lista: solo una caja puede cobrarlo. */
    public function recuperarEspera(Request $request, int $espera): JsonResponse
    {
        $sucursal = $this->activa->exigir($request->user());

        $recuperada = DB::transaction(function () use ($espera, $sucursal): VentaEnEspera {
            $registro = VentaEnEspera::query()->with('cliente')->where('sucursal_id', $sucursal->id)->lockForUpdate()->find($espera)
                ?? throw new OperacionDeVentaInvalida('Otra persona ya recuperó o quitó esta venta.');
            $registro->delete();

            return $registro;
        });

        return response()->json([
            'lineas' => $recuperada->lineas,
            'cliente' => $recuperada->cliente ? ResumenCliente::de(collect([$recuperada->cliente]))[0] : null,
        ]);
    }

    public function quitarEspera(Request $request, int $espera): RedirectResponse
    {
        VentaEnEspera::query()->where('sucursal_id', $this->activa->exigir($request->user())->id)->whereKey($espera)->delete();

        return back();
    }
}
