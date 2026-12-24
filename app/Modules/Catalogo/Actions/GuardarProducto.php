<?php

namespace App\Modules\Catalogo\Actions;

use App\Models\User;
use App\Modules\Catalogo\Exceptions\CatalogoInvalido;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Marca;
use App\Modules\Catalogo\Models\PrecioCantidad;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Cantidad;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Guarda la ficha junto con sus códigos de barras y presentaciones. */
class GuardarProducto
{
    public function __construct(private readonly Auditor $auditor) {}

    /** @param  array<string, mixed>  $datos  Validados por `GuardarProductoRequest`. */
    public function ejecutar(User $actor, array $datos, ?Producto $producto = null): Producto
    {
        return DB::transaction(function () use ($actor, $datos, $producto): Producto {
            $esNuevo = $producto === null;
            $producto = $esNuevo ? new Producto : Producto::query()->lockForUpdate()->findOrFail($producto->id);
            $antes = $esNuevo ? [] : $this->ficha($producto);

            $producto->fill(Arr::except($datos, ['codigos', 'presentaciones', 'escalas', 'marca', 'codigo_interno']));

            // Sin bien sujeto no queda un porcentaje suelto.
            if (blank($producto->detraccion_codigo)) {
                $producto->detraccion_codigo = null;
                $producto->detraccion_porcentaje = null;
            }
            $producto->marca_id = filled($datos['marca'] ?? null)
                ? Marca::query()->firstOrCreate(['nombre' => $datos['marca']])->id
                : null;

            if (! $esNuevo && $producto->isDirty(['unidad_id', 'es_servicio']) && $producto->tieneMovimientos()) {
                throw new CatalogoInvalido('Este producto ya tiene movimientos: no se puede cambiar su unidad ni convertirlo en servicio.');
            }

            if (filled($datos['codigo_interno'] ?? null)) {
                $producto->codigo_interno = $datos['codigo_interno'];
            }

            if ($producto->es_servicio) {
                $producto->controla_vencimiento = false;
            }

            // Al dejar de controlar, sus lotes se cierran: si vuelve a controlar, empieza de cero.
            $cierraLotes = ! $esNuevo && $producto->isDirty('controla_vencimiento') && ! $producto->controla_vencimiento;
            $producto->save();

            if ($cierraLotes) {
                Lote::query()->where('producto_id', $producto->id)->where('cantidad', '>', 0)->update(['cantidad' => 0]);
            }

            if ($producto->codigo_interno === null) {
                $producto->update(['codigo_interno' => $this->codigoLibre($producto->id)]);
            }

            $this->sincronizar($producto, $datos['codigos'], $producto->es_servicio ? [] : $datos['presentaciones']);

            // La carga desde Excel no los toca: solo se cambian si vienen.
            if (array_key_exists('escalas', $datos)) {
                $producto->escalas()->delete();
                $producto->escalas()->createMany($datos['escalas']);
            }

            $despues = $this->ficha($producto);

            if ($esNuevo) {
                $this->auditor->registrar(AccionAuditada::ProductoCreado, $actor, $producto, $producto->nombre, despues: $despues);
            } else {
                $this->auditor->registrarCambios(AccionAuditada::ProductoActualizado, $actor, $producto, $producto->nombre, $antes, $despues);
            }

            return $producto;
        }, attempts: 3);
    }

    /**
     * @param  list<string>  $codigos
     * @param  list<array<string, mixed>>  $presentaciones
     */
    private function sincronizar(Producto $producto, array $codigos, array $presentaciones): void
    {
        $producto->codigos()->delete();
        $producto->presentaciones()->whereNotIn('id', array_filter(array_column($presentaciones, 'id')))->delete();

        foreach ($codigos as $codigo) {
            $producto->codigos()->create(['codigo' => Str::upper($codigo)]);
        }

        foreach ($presentaciones as $datos) {
            $presentacion = $producto->presentaciones()->firstOrNew(['id' => $datos['id'] ?? null]);
            $presentacion->fill(Arr::only($datos, ['nombre', 'unidad_id', 'factor', 'precio_venta']))->save();

            if (filled($datos['codigo'] ?? null)) {
                $producto->codigos()->create(['codigo' => Str::upper($datos['codigo']), 'presentacion_id' => $presentacion->id]);
            }
        }
    }

    private function codigoLibre(int $id): string
    {
        $codigo = 'P'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);

        for ($intento = 1; $this->ocupado($codigo); $intento++) {
            $codigo = "P{$id}-{$intento}";
        }

        return $codigo;
    }

    private function ocupado(string $codigo): bool
    {
        return Producto::query()->where('codigo_interno', $codigo)->exists()
            || CodigoBarras::query()->where('codigo', $codigo)->exists();
    }

    /** @return array<string, mixed> Con nombres en vez de IDs, para el historial. */
    private function ficha(Producto $producto): array
    {
        $producto = Producto::query()->with(['categoria.padre', 'marca', 'unidad', 'codigos', 'presentaciones', 'escalas'])->findOrFail($producto->id);

        return [
            ...$producto->only(['codigo_interno', 'nombre', 'precio_venta', 'afecto_icbper', 'detraccion_codigo', 'detraccion_porcentaje', 'es_servicio', 'controla_vencimiento', 'activo']),
            'categoria' => $producto->categoria?->nombreCompleto(),
            'marca' => $producto->marca?->nombre,
            'unidad' => $producto->unidad->nombre,
            'igv' => $producto->tip_afe_igv->etiqueta(),
            'codigos' => $producto->codigos->pluck('codigo')->sort()->implode(', '),
            'presentaciones' => $producto->presentaciones->sortBy('id')
                ->map(fn (Presentacion $presentacion): string => "{$presentacion->nombre} (x{$presentacion->factor}, S/ {$presentacion->precio_venta})")
                ->implode(', '),
            'precios_por_cantidad' => $producto->escalas
                ->map(fn (PrecioCantidad $escala): string => 'desde '.Cantidad::de($escala->desde)->legible().": S/ {$escala->precio}")
                ->implode(', '),
        ];
    }
}
