<?php

namespace App\Modules\Catalogo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Models\PrecioSucursal;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dinero;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Precios propios de cada sucursal. Lo que no se indica sigue el precio del
 * catálogo, también cuando este cambia.
 */
class PrecioSucursalController extends Controller
{
    public function ver(Request $request, Producto $producto): JsonResponse
    {
        $producto->load(['unidad', 'presentaciones', 'preciosSucursal']);

        return response()->json([
            'sucursales' => $this->sucursales($request)->map->only(['id', 'nombre'])->values(),
            'filas' => $this->filas($producto),
            'precios' => $producto->preciosSucursal->map->only(['sucursal_id', 'presentacion_id', 'precio'])->values(),
        ]);
    }

    public function guardar(Request $request, Producto $producto, Auditor $auditor): JsonResponse
    {
        $sucursales = $this->sucursales($request);
        $datos = $request->validate([
            'precios' => ['present', 'array', 'list', 'max:500'],
            'precios.*.sucursal_id' => ['required', 'integer', Rule::in($sucursales->modelKeys())],
            'precios.*.presentacion_id' => ['nullable', 'integer', Rule::in($producto->presentaciones()->pluck('id'))],
            'precios.*.precio' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999'],
        ], [
            'precios.*.sucursal_id.in' => 'Una de las sucursales ya no está activa. Recarga la página.',
            'precios.*.presentacion_id.in' => 'Una de las presentaciones ya no existe. Recarga la página.',
            'precios.*.precio.gt' => 'El precio debe ser mayor que cero.',
            'precios.*.precio.decimal' => 'Usa como máximo dos decimales en el precio.',
        ]);

        $producto->load(['unidad', 'presentaciones']);
        $generales = collect($this->filas($producto))->pluck('general', 'presentacion_id');
        $nuevos = [];

        foreach ($datos['precios'] as $fila) {
            $clave = "{$fila['sucursal_id']}-".($fila['presentacion_id'] ?? 0);

            if (isset($nuevos[$clave])) {
                throw ValidationException::withMessages(['precios' => 'Hay un precio repetido para la misma sucursal.']);
            }

            $precio = (string) Dinero::de((string) $fila['precio']);

            // Igual al del catálogo no es un precio propio: seguirá sus cambios.
            if ($precio !== ($generales[$fila['presentacion_id'] ?? ''] ?? null)) {
                $nuevos[$clave] = ['sucursal_id' => (int) $fila['sucursal_id'], 'presentacion_id' => $fila['presentacion_id'] ?? null, 'precio' => $precio];
            }
        }

        DB::transaction(function () use ($producto, $sucursales, $nuevos, $auditor, $request): void {
            $antes = $this->resumen($producto, $sucursales);
            $producto->preciosSucursal()->whereIn('sucursal_id', $sucursales->modelKeys())->delete();
            $producto->preciosSucursal()->createMany(array_values($nuevos));
            $despues = $this->resumen($producto, $sucursales);

            $auditor->registrarCambios(AccionAuditada::ProductoActualizado, $request->user(), $producto, $producto->nombre,
                [...array_fill_keys(array_keys($despues), null), ...$antes],
                [...array_fill_keys(array_keys($antes), null), ...$despues]);
        });

        return response()->json(['mensaje' => $nuevos === []
            ? 'Todas las sucursales venden al precio del catálogo.'
            : 'Precios por sucursal guardados.']);
    }

    /**
     * Solo las sucursales en que trabaja quien edita: el encargado de una no fija
     * los precios de otra. Al guardar solo se tocan estas.
     *
     * @return Collection<int, Sucursal>
     */
    private function sucursales(Request $request): Collection
    {
        return $request->user()->sucursalesDisponibles()->sortBy('cod_local')->values();
    }

    /** @return list<array{presentacion_id: int|null, nombre: string, general: string}> */
    private function filas(Producto $producto): array
    {
        return [
            ['presentacion_id' => null, 'nombre' => $producto->unidad->nombre, 'general' => $producto->precio_venta],
            ...$producto->presentaciones->map(fn (Presentacion $presentacion): array => [
                'presentacion_id' => $presentacion->id, 'nombre' => $presentacion->nombre, 'general' => $presentacion->precio_venta,
            ])->values()->all(),
        ];
    }

    /**
     * «Precio en Sucursal (Caja x 12)» => «5.50», para el historial.
     *
     * @param  Collection<int, Sucursal>  $sucursales
     * @return array<string, string>
     */
    private function resumen(Producto $producto, Collection $sucursales): array
    {
        $nombres = collect($this->filas($producto))->pluck('nombre', 'presentacion_id');

        return PrecioSucursal::query()->where('producto_id', $producto->id)->get()
            ->mapWithKeys(fn (PrecioSucursal $precio): array => [
                'Precio en '.($sucursales->find($precio->sucursal_id)->nombre ?? "sucursal {$precio->sucursal_id}").' ('.$nombres[$precio->presentacion_id ?? ''].')' => $precio->precio,
            ])->all();
    }
}
