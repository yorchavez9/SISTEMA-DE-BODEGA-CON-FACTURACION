<?php

namespace App\Modules\Ventas\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\EstadoCotizacion;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Cotizacion;
use App\Modules\Ventas\Services\ArmarLineas;
use App\Modules\Ventas\Services\LineaVenta;
use App\Support\Dinero;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Guarda el carrito como presupuesto, con los precios vigentes. */
class GuardarCotizacion
{
    /**
     * @param  list<array{producto_id: int|string, presentacion_id?: int|string|null, cantidad: int|float|string, descuento: int|float|string}>  $lineas
     */
    public function ejecutar(User $usuario, Sucursal $sucursal, ?Cliente $cliente, CarbonImmutable $venceEl, ?string $nota, array $lineas): Cotizacion
    {
        $empresa = $sucursal->empresa;

        if ($empresa->regimen === null) {
            throw new OperacionDeVentaInvalida("Falta elegir el régimen tributario de {$empresa->nombre()} en Configuración.");
        }

        $armadas = ArmarLineas::desde($lineas, $empresa->igv_tasa, $usuario, $sucursal->id);
        $suma = fn (string $campo): Dinero => array_reduce($armadas, fn (Dinero $total, LineaVenta $linea): Dinero => $total->sumar($linea->{$campo}), Dinero::cero());

        if ($suma('total')->esCero()) {
            throw new OperacionDeVentaInvalida('El total de la cotización no puede ser cero.');
        }

        return DB::transaction(function () use ($usuario, $sucursal, $cliente, $venceEl, $nota, $armadas, $suma, $empresa): Cotizacion {
            $cotizacion = Cotizacion::query()->create([
                'sucursal_id' => $sucursal->id,
                'user_id' => $usuario->id,
                'cliente_id' => $cliente?->id,
                'estado' => EstadoCotizacion::Vigente,
                'vence_el' => $venceEl,
                'nota' => $nota,
                'igv_tasa' => $empresa->igv_tasa,
                'subtotal' => (string) $suma('base'),
                'descuento' => (string) $suma('descuento'),
                'impuestos' => (string) $suma('impuesto'),
                'icbper' => (string) $suma('icbper'),
                'total' => (string) $suma('total'),
            ]);

            foreach ($armadas as $linea) {
                $cotizacion->detalles()->create([
                    'producto_id' => $linea->producto->id,
                    'presentacion_id' => $linea->presentacion?->id,
                    'descripcion' => $linea->producto->nombre,
                    'presentacion' => $linea->presentacion->nombre ?? $linea->producto->unidad->nombre,
                    'cantidad' => (string) $linea->cantidad,
                    'precio_unitario' => $linea->precio,
                    'descuento' => (string) $linea->descuento,
                    'total' => (string) $linea->total,
                ]);
            }

            return $cotizacion;
        });
    }
}
