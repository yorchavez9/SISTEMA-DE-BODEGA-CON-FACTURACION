<?php

namespace App\Modules\Inventario\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\Cantidad;
use App\Support\Dinero;
use App\Support\Orden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VencimientoController extends Controller
{
    private const array VISTAS = ['proximos', 'vencidos', 'todos'];

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $verCostos = $request->user()->can(Permiso::CostosVer->value);
        $buscar = $request->string('buscar')->trim()->toString();
        $vista = in_array($request->query('ver'), self::VISTAS, true) ? (string) $request->query('ver') : 'proximos';
        $hoy = today()->toDateString();
        $dias = Configuracion::avisos()['dias_por_vencer'];
        $limite = today()->addDays($dias)->toDateString();

        // Solo lotes con stock de productos que controlan vencimiento.
        $base = fn (): Builder => Lote::query()
            ->join('productos', 'productos.id', '=', 'lotes.producto_id')
            ->leftJoin('existencias', fn ($union) => $union->on('existencias.producto_id', 'lotes.producto_id')->on('existencias.sucursal_id', 'lotes.sucursal_id'))
            ->where('lotes.sucursal_id', $sucursal->id)
            ->where('lotes.cantidad', '>', 0)
            ->where('productos.controla_vencimiento', true);
        $resumen = $base()->toBase()->selectRaw(
            'COALESCE(SUM(lotes.vence_el < ?), 0) AS vencidos,
             COALESCE(SUM(lotes.vence_el >= ? AND lotes.vence_el <= ?), 0) AS proximos,
             COALESCE(SUM(CASE WHEN lotes.vence_el < ? THEN lotes.cantidad * COALESCE(existencias.costo_promedio, 0) END), 0) AS valor_vencido,
             COALESCE(SUM(CASE WHEN lotes.vence_el >= ? AND lotes.vence_el <= ? THEN lotes.cantidad * COALESCE(existencias.costo_promedio, 0) END), 0) AS valor_proximo',
            [$hoy, $hoy, $limite, $hoy, $hoy, $limite],
        )->first();

        return Inertia::render('inventario/vencimientos', [
            'filtros' => ['buscar' => $buscar, 'ver' => $vista],
            'dias' => $dias,
            'resumen' => [
                'vencidos' => (int) ($resumen->vencidos ?? 0),
                'proximos' => (int) ($resumen->proximos ?? 0),
                'valor_vencido' => $verCostos ? (string) Dinero::redondear((string) ($resumen->valor_vencido ?? 0)) : null,
                'valor_proximo' => $verCostos ? (string) Dinero::redondear((string) ($resumen->valor_proximo ?? 0)) : null,
                'sin_fecha' => $this->productosSinFecha($sucursal->id),
            ],
            'lotes' => $base()
                ->when($buscar !== '', fn (Builder $consulta) => $consulta->whereIn('lotes.producto_id', Producto::query()->select('id')->buscar($buscar)))
                ->when($vista === 'proximos', fn (Builder $consulta) => $consulta->where('lotes.vence_el', '<=', $limite))
                ->when($vista === 'vencidos', fn (Builder $consulta) => $consulta->where('lotes.vence_el', '<', $hoy))
                ->with('producto.unidad')
                ->select('lotes.*', 'existencias.costo_promedio')
                ->orderBy('lotes.vence_el')->orderBy('lotes.id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, [
                    'producto' => 'productos.nombre',
                    'vence' => 'lotes.vence_el',
                    'cantidad' => 'lotes.cantidad',
                    ...$verCostos ? ['valor' => DB::raw('lotes.cantidad * COALESCE(existencias.costo_promedio, 0)')] : [],
                ]))
                ->paginate(50)
                ->withQueryString()
                ->through(fn (Lote $lote): array => [
                    'id' => $lote->id,
                    'producto' => $lote->producto->nombre,
                    'codigo_interno' => $lote->producto->codigo_interno,
                    'unidad' => $lote->producto->unidad->nombre,
                    'decimales' => $lote->producto->unidad->permite_decimales,
                    'lote' => $lote->codigo,
                    'vence_el' => $lote->vence_el->toDateString(),
                    'dias' => (int) today()->diffInDays($lote->vence_el, false),
                    'cantidad' => $lote->cantidad,
                    'valor' => $verCostos ? (string) Cantidad::de($lote->cantidad)->importe((string) ($lote->getAttribute('costo_promedio') ?? '0')) : null,
                ]),
        ]);
    }

    public function baja(Request $request, Lote $lote, RegistrarMovimiento $accion): RedirectResponse
    {
        abort_unless($this->activa->exigir($request->user())->id === $lote->sucursal_id, 404);
        $datos = $request->validate([
            'cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        $accion->bajaDeLote($request->user(), $lote, Cantidad::de((string) $datos['cantidad']), $datos['motivo']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se retiró del stock: {$lote->producto->nombre}."]);

        return back();
    }

    /** Productos que controlan vencimiento y tienen stock que no está en ningún lote. */
    private function productosSinFecha(int $sucursal): int
    {
        return DB::table('existencias')
            ->join('productos', 'productos.id', '=', 'existencias.producto_id')
            ->where('existencias.sucursal_id', $sucursal)
            ->where('productos.controla_vencimiento', true)
            ->where('existencias.cantidad', '>', DB::raw('(SELECT COALESCE(SUM(l.cantidad), 0) FROM lotes l WHERE l.producto_id = existencias.producto_id AND l.sucursal_id = existencias.sucursal_id)'))
            ->count();
    }
}
