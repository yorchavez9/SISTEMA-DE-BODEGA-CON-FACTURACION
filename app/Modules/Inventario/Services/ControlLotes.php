<?php

namespace App\Modules\Inventario\Services;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Support\Cantidad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Lleva las fechas de vencimiento dentro del stock. Regla: la suma de los
 * lotes nunca supera la existencia; la diferencia es stock "sin fecha".
 *
 * - Una entrada con fechas crea sus lotes; sin fechas, queda sin fecha.
 * - Una salida consume primero lo indicado (el lote elegido, o los lotes que
 *   trajo el mismo origen, como la compra que se anula); luego, lo sin fecha
 *   (es lo más antiguo); y al final, el lote que vence primero.
 *
 * Se llama con la existencia ya bloqueada, así que nadie más toca estos lotes.
 */
class ControlLotes
{
    /**
     * Antes de escribir el kardex, que no se modifica después: consume los
     * lotes de una salida, o revisa los de una entrada.
     *
     * @return list<array{vence_el: string, codigo: string|null, cantidad: string}> Lo que se consumirá o creará.
     */
    public function preparar(LineaStock $linea, int $sucursal, Cantidad $saldo, ?Model $origen): array
    {
        return $linea->cantidad->esNegativa()
            ? $this->consumir($linea, $sucursal, $saldo, $origen)
            : $this->agrupar($linea);
    }

    /**
     * Crea los lotes de una entrada, ya con su movimiento.
     *
     * @param  list<array{vence_el: string, codigo: string|null, cantidad: string}>  $lotes  Los de `preparar`.
     */
    public function crear(MovimientoStock $movimiento, array $lotes): void
    {
        if (Cantidad::de($movimiento->cantidad)->esNegativa()) {
            return;
        }

        foreach ($lotes as $lote) {
            Lote::query()->create([
                'producto_id' => $movimiento->producto_id,
                'sucursal_id' => $movimiento->sucursal_id,
                'vence_el' => $lote['vence_el'],
                'codigo' => $lote['codigo'],
                'inicial' => $lote['cantidad'],
                'cantidad' => $lote['cantidad'],
                'movimiento_stock_id' => $movimiento->id,
            ]);
        }
    }

    /**
     * Lotes que salieron por `$salida` con ese origen y todavía no volvieron,
     * de lo que vence antes a lo que vence después, hasta `$cantidad`.
     *
     * @param  list<TipoMovimiento>  $retornos  Movimientos que ya devolvieron parte.
     * @return list<EntradaLote>
     */
    public function porDevolver(Model $origen, Producto $producto, TipoMovimiento $salida, array $retornos, Cantidad $cantidad): array
    {
        if (! $producto->controla_vencimiento) {
            return [];
        }

        $saldos = [];

        foreach (MovimientoStock::query()->where('origen_tipo', self::tipo($origen))->where('origen_id', $origen->getKey())
            ->where('producto_id', $producto->id)->whereIn('tipo', [$salida, ...$retornos])->whereNotNull('lotes')->get() as $movimiento) {
            foreach ($movimiento->lotes ?? [] as $lote) {
                $clave = $lote['vence_el'].'|'.$lote['codigo'];
                $actual = $saldos[$clave] ?? Cantidad::de(0);
                $saldos[$clave] = $movimiento->tipo === $salida ? $actual->sumar(Cantidad::de($lote['cantidad'])) : $actual->restar(Cantidad::de($lote['cantidad']));
            }
        }

        ksort($saldos);
        $pendiente = $cantidad;
        $entradas = [];

        foreach ($saldos as $clave => $disponible) {
            if ($pendiente->esCero() || ! $disponible->esMayorQue(Cantidad::de(0))) {
                continue;
            }

            [$fecha, $codigo] = explode('|', $clave, 2);
            $toma = $disponible->esMayorQue($pendiente) ? $pendiente : $disponible;
            $entradas[] = new EntradaLote($fecha, $codigo === '' ? null : $codigo, $toma);
            $pendiente = $pendiente->restar($toma);
        }

        return $entradas;
    }

    /** @return list<array{vence_el: string, codigo: string|null, cantidad: string}> */
    private function agrupar(LineaStock $linea): array
    {
        $agrupadas = [];

        foreach ($linea->lotes as $entrada) {
            $clave = $entrada->venceEl.'|'.$entrada->codigo;
            $agrupadas[$clave] = new EntradaLote($entrada->venceEl, $entrada->codigo, isset($agrupadas[$clave]) ? $agrupadas[$clave]->cantidad->sumar($entrada->cantidad) : $entrada->cantidad);
        }

        $total = array_reduce($agrupadas, fn (Cantidad $suma, EntradaLote $entrada): Cantidad => $suma->sumar($entrada->cantidad), Cantidad::de(0));

        if ($total->esMayorQue($linea->cantidad)) {
            throw new OperacionDeInventarioInvalida("Los lotes de {$linea->producto->nombre} suman más de lo que entra.");
        }

        $creados = [];

        foreach ($agrupadas as $entrada) {
            if ($entrada->cantidad->esCero()) {
                continue;
            }

            $creados[] = ['vence_el' => $entrada->venceEl, 'codigo' => $entrada->codigo, 'cantidad' => (string) $entrada->cantidad];
        }

        return $creados;
    }

    /** @return list<array{vence_el: string, codigo: string|null, cantidad: string}> */
    private function consumir(LineaStock $linea, int $sucursal, Cantidad $saldo, ?Model $origen): array
    {
        $vigentes = fn (): Builder => Lote::query()
            ->where('producto_id', $linea->producto->id)
            ->where('sucursal_id', $sucursal)
            ->where('cantidad', '>', 0)
            ->orderBy('vence_el')->orderBy('id');
        $pendiente = $linea->cantidad->negada();
        $consumidos = [];

        if ($linea->deLote !== null) {
            $lote = $vigentes()->whereKey($linea->deLote)->lockForUpdate()->first()
                ?? throw new OperacionDeInventarioInvalida('Ese lote ya no tiene stock.');

            if ($pendiente->esMayorQue(Cantidad::de($lote->cantidad))) {
                throw new OperacionDeInventarioInvalida("De ese lote de {$linea->producto->nombre} quedan {$lote->cantidad}.");
            }

            $pendiente = $this->tomar(new Collection([$lote]), $pendiente, $consumidos);
        } elseif ($origen !== null) {
            $pendiente = $this->tomar($vigentes()->whereHas('movimiento', fn (Builder $mov) => $mov
                ->where('origen_tipo', self::tipo($origen))->where('origen_id', $origen->getKey()))->lockForUpdate()->get(), $pendiente, $consumidos);
        }

        // Lo que quede por salir sale primero de lo sin fecha: solo se tocan lotes si no alcanza.
        $lotes = $vigentes()->lockForUpdate()->get();
        $enLotes = $lotes->reduce(fn (Cantidad $suma, Lote $lote): Cantidad => $suma->sumar(Cantidad::de($lote->cantidad)), Cantidad::de(0));

        if ($enLotes->esMayorQue($saldo)) {
            $this->tomar($lotes, $enLotes->restar($saldo), $consumidos);
        }

        return array_values($consumidos);
    }

    /**
     * Descuenta de los lotes en orden y anota lo tomado.
     *
     * @param  Collection<int, Lote>  $lotes
     * @param  array<string, array{vence_el: string, codigo: string|null, cantidad: string}>  $consumidos
     * @return Cantidad Lo que faltó tomar.
     */
    private function tomar(Collection $lotes, Cantidad $pendiente, array &$consumidos): Cantidad
    {
        foreach ($lotes as $lote) {
            if ($pendiente->esCero()) {
                break;
            }

            $quedan = Cantidad::de($lote->cantidad);
            $toma = $quedan->esMayorQue($pendiente) ? $pendiente : $quedan;
            $lote->update(['cantidad' => (string) $quedan->restar($toma)]);
            $pendiente = $pendiente->restar($toma);

            $clave = $lote->vence_el->toDateString().'|'.$lote->codigo;
            $antes = Cantidad::de($consumidos[$clave]['cantidad'] ?? '0');
            $consumidos[$clave] = ['vence_el' => $lote->vence_el->toDateString(), 'codigo' => $lote->codigo, 'cantidad' => (string) $antes->sumar($toma)];
        }

        return $pendiente;
    }

    private static function tipo(Model $origen): string
    {
        return Str::snake(class_basename($origen));
    }
}
