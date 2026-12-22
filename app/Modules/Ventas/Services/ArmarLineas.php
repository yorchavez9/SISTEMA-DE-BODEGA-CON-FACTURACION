<?php

namespace App\Modules\Ventas\Services;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Services\PreciosSucursal;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;

/**
 * Convierte lo que envía el carrito en líneas con precios de la base de datos.
 * Lo usan la venta y la cotización: las dos validan igual cantidades,
 * presentaciones y descuentos.
 */
final class ArmarLineas
{
    /**
     * @param  list<array{producto_id: int|string, presentacion_id?: int|string|null, cantidad: int|float|string, descuento: int|float|string}>  $lineas
     * @param  int  $sucursalId  Donde se vende: manda su precio, si tiene uno propio.
     * @return list<LineaVenta>
     */
    public static function desde(array $lineas, string $igvTasa, ?User $usuario, int $sucursalId): array
    {
        $productos = Producto::query()->with(['unidad', 'presentaciones.unidad', 'escalas'])
            ->findMany(array_column($lineas, 'producto_id'))->keyBy('id');
        PreciosSucursal::aplicar($productos, $sucursalId);
        $tope = Configuracion::descuentoMaximo();

        return array_map(function (array $datos) use ($productos, $igvTasa, $tope, $usuario): LineaVenta {
            $producto = $productos[(int) $datos['producto_id']];
            $presentacion = null;

            if (filled($datos['presentacion_id'] ?? null)) {
                $presentacion = $producto->presentaciones->firstWhere('id', (int) $datos['presentacion_id'])
                    ?? throw new OperacionDeVentaInvalida("Una presentación de {$producto->nombre} ya no existe. Quítala y agrégala de nuevo.");
            }

            $cantidad = Cantidad::de((string) $datos['cantidad']);

            if (! $cantidad->esEntera() && ($presentacion !== null || ! $producto->unidad->permite_decimales)) {
                throw new OperacionDeVentaInvalida("{$producto->nombre} se vende en cantidades enteras.");
            }

            try {
                $linea = new LineaVenta($producto, $presentacion, $cantidad, Dinero::de((string) $datos['descuento']), $igvTasa, config()->string('bodega.icbper'));
            } catch (RoundingNecessaryException) {
                throw new OperacionDeVentaInvalida("Usa como máximo tres decimales en la cantidad de {$producto->nombre}.");
            }

            self::comprobarDescuento($linea, $tope, $usuario);

            if ($linea->base->esNegativo()) {
                throw new OperacionDeVentaInvalida("El precio de {$producto->nombre} no cubre el impuesto a las bolsas.");
            }

            return $linea;
        }, $lineas);
    }

    private static function comprobarDescuento(LineaVenta $linea, string $tope, ?User $usuario): void
    {
        if ($linea->descuento->esCero()) {
            return;
        }

        if (! $usuario?->can(Permiso::VentasDescontar->value)) {
            throw new OperacionDeVentaInvalida('No tienes permiso para dar descuentos.');
        }

        $maximo = Dinero::de(BigDecimal::of($tope)->multipliedBy($linea->bruto->decimal())->dividedBy(100, Dinero::DECIMALES, RoundingMode::Down));

        if ($linea->descuento->esMayorQue($maximo)) {
            throw new OperacionDeVentaInvalida("El descuento de {$linea->producto->nombre} supera el {$tope} % permitido: máximo S/ {$maximo}.");
        }
    }
}
