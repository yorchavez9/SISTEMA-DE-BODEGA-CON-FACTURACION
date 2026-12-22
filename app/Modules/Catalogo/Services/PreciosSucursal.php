<?php

namespace App\Modules\Catalogo\Services;

use App\Modules\Catalogo\Models\PrecioSucursal;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Model;

/**
 * Pone en los productos el precio de la sucursal donde se vende. Desde ahí,
 * el carrito, el cobro, la cotización y las etiquetas usan el mismo cálculo
 * de siempre, sin saber de sucursales.
 */
final class PreciosSucursal
{
    /**
     * Cambia el precio solo en memoria y sin marcarlo como modificado: si algo
     * guardara el producto, no escribiría el precio de la sucursal en el catálogo.
     * Las presentaciones deben venir cargadas.
     *
     * @param  iterable<Producto>  $productos
     */
    public static function aplicar(iterable $productos, int $sucursalId): void
    {
        $productos = collect($productos)->keyBy('id');

        if ($productos->isEmpty()) {
            return;
        }

        $precios = PrecioSucursal::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('producto_id', $productos->keys())
            ->get();

        foreach ($precios as $precio) {
            $producto = $productos[$precio->producto_id];
            $destino = $precio->presentacion_id === null
                ? $producto
                : $producto->presentaciones->first(fn (Presentacion $presentacion): bool => $presentacion->id === $precio->presentacion_id);

            if ($destino !== null) {
                self::fijar($destino, $precio->precio);
            }
        }
    }

    private static function fijar(Model $modelo, string $precio): void
    {
        $modelo->setAttribute('precio_venta', $precio);
        $modelo->syncOriginalAttribute('precio_venta');
    }
}
