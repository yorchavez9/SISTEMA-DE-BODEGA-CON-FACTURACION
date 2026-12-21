<?php

namespace App\Modules\Inventario\Actions;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Modules\Inventario\Services\EntradaLote;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Support\Cantidad;
use Illuminate\Support\Facades\DB;

/** Movimientos manuales de un producto: entrada, salida o ajuste por conteo. */
class RegistrarMovimiento
{
    public function __construct(private readonly StockService $stock) {}

    /** @param  string|null  $venceEl  Si se indica, todo lo que entra queda en ese lote. */
    public function entrada(User $usuario, Sucursal $sucursal, Producto $producto, Cantidad $cantidad, string $costo, string $motivo, ?string $venceEl = null, ?string $lote = null): MovimientoStock
    {
        $lotes = $venceEl !== null && $producto->controla_vencimiento ? [new EntradaLote($venceEl, $lote, $cantidad)] : [];

        return $this->mover($usuario, $sucursal, TipoMovimiento::Entrada, new LineaStock($producto, $cantidad, $costo, $lotes), $motivo);
    }

    /** Retira lo que queda de un lote, por ejemplo porque venció. */
    public function bajaDeLote(User $usuario, Lote $lote, Cantidad $cantidad, string $motivo): MovimientoStock
    {
        return $this->mover($usuario, $lote->sucursal, TipoMovimiento::Salida, new LineaStock($lote->producto, $cantidad->negada(), deLote: $lote->id), $motivo);
    }

    public function salida(User $usuario, Sucursal $sucursal, Producto $producto, Cantidad $cantidad, string $motivo): MovimientoStock
    {
        return $this->mover($usuario, $sucursal, TipoMovimiento::Salida, new LineaStock($producto, $cantidad->negada()), $motivo);
    }

    /**
     * @param  Cantidad  $esperada  Stock que veía la persona al contar. Si cambió, el conteo ya no vale.
     */
    public function ajuste(User $usuario, Sucursal $sucursal, Producto $producto, Cantidad $contada, Cantidad $esperada, string $motivo): MovimientoStock
    {
        return DB::transaction(function () use ($usuario, $sucursal, $producto, $contada, $esperada, $motivo): MovimientoStock {
            $actual = Cantidad::de($this->stock->bloquear($sucursal, [$producto->id])[$producto->id]->cantidad);

            if (! $actual->esIgualA($esperada)) {
                throw new OperacionDeInventarioInvalida("El stock de {$producto->nombre} cambió mientras contabas. Ahora es {$actual->legible()}: revisa y vuelve a intentarlo.");
            }

            $diferencia = $contada->restar($actual);

            if ($diferencia->esCero()) {
                throw new OperacionDeInventarioInvalida('El conteo coincide con el stock: no hay nada que ajustar.');
            }

            return $this->stock->mover($sucursal, TipoMovimiento::Ajuste, $usuario, [new LineaStock($producto, $diferencia)], motivo: $motivo)[0];
        }, attempts: 3);
    }

    private function mover(User $usuario, Sucursal $sucursal, TipoMovimiento $tipo, LineaStock $linea, string $motivo): MovimientoStock
    {
        return DB::transaction(
            fn (): MovimientoStock => $this->stock->mover($sucursal, $tipo, $usuario, [$linea], motivo: $motivo)[0],
            attempts: 3,
        );
    }
}
