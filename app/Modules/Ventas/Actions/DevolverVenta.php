<?php

namespace App\Modules\Ventas\Actions;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Facturacion\Enums\TramiteDevolucion;
use App\Modules\Facturacion\Jobs\TramitarDevolucion;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Services\ControlLotes;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Devolución de una parte o de toda la venta. Primero reduce lo que el cliente
 * debe y solo el resto sale de la caja.
 */
class DevolverVenta
{
    public function __construct(
        private readonly CajaService $cajas,
        private readonly StockService $stock,
        private readonly Auditor $auditor,
        private readonly ControlLotes $lotes,
    ) {}

    /** @param  list<array{detalle_id: int, cantidad: Cantidad, reingresa: bool}>  $lineas */
    public function ejecutar(User $usuario, Venta $venta, array $lineas, string $motivo, ?MetodoPago $metodo): Devolucion
    {
        if ($venta->es_deuda_anterior) {
            throw new OperacionDeVentaInvalida('Una deuda anterior no tiene productos que devolver.');
        }

        // El administrador suele devolver sin tener caja propia: sale de la que cobró.
        $sesion = $this->cajas->abierta($usuario, $venta->sucursal)
            ?? ($venta->sesion?->cerrada_at === null ? $venta->sesion : null);

        return DB::transaction(function () use ($usuario, $venta, $lineas, $motivo, $metodo, $sesion): Devolucion {
            $sesion = $sesion === null ? null : $this->cajas->bloquear($sesion);
            $venta = Venta::query()->lockForUpdate()->findOrFail($venta->id);
            $detalles = $venta->detalles()->with('producto.unidad')->lockForUpdate()->get()->keyBy('id');

            $total = Dinero::cero();
            $filas = [];
            $entradas = [];

            foreach ($lineas as $linea) {
                $detalle = $detalles[$linea['detalle_id']] ?? throw new OperacionDeVentaInvalida('Ese producto no es de esta venta.');
                $antes = Cantidad::de($detalle->devuelta);
                $despues = $antes->sumar($linea['cantidad']);

                if ($despues->esMayorQue(Cantidad::de($detalle->cantidad))) {
                    throw new OperacionDeVentaInvalida("No se puede devolver más {$detalle->descripcion} de lo que se vendió.");
                }

                // Se calcula sobre lo acumulado: al devolver todo, la suma es exacta.
                $importe = self::valor($detalle, $despues)->restar(self::valor($detalle, $antes));
                $total = $total->sumar($importe);
                $detalle->update(['devuelta' => (string) $despues]);
                $filas[] = [
                    'venta_detalle_id' => $detalle->id,
                    'cantidad' => (string) $linea['cantidad'],
                    'importe' => (string) $importe,
                    'reingresa_stock' => $linea['reingresa'] && ! $detalle->producto->es_servicio,
                ];

                if ($linea['reingresa'] && ! $detalle->producto->es_servicio) {
                    $unidades = Cantidad::de(BigDecimal::of($detalle->factor)->multipliedBy($linea['cantidad']->decimal()));
                    // Vuelve con las fechas de lo que se vendió.
                    $entradas[] = new LineaStock($detalle->producto, $unidades, $detalle->costo_unitario, $this->lotes->porDevolver($venta, $detalle->producto, TipoMovimiento::Venta, [TipoMovimiento::Devolucion], $unidades));
                }
            }

            $saldo = Dinero::de($venta->saldo);
            $aDeuda = $total->esMayorQue($saldo) ? $saldo : $total;
            $pagado = $this->pagado($venta);
            $reembolso = $total->restar($aDeuda);
            // Lo que se redondeó al cobrar nunca entró a la caja.
            $reembolso = $reembolso->esMayorQue($pagado) ? $pagado : $reembolso;

            if (! $reembolso->esCero() && $metodo === null) {
                throw new OperacionDeVentaInvalida('Elige cómo se devuelve el dinero.');
            }

            $devolucion = $venta->devoluciones()->create([
                'user_id' => $usuario->id,
                'metodo_pago_id' => $reembolso->esCero() ? null : $metodo?->id,
                'motivo' => $motivo,
                'total' => (string) $total,
                'reembolso' => (string) $reembolso,
            ]);
            $devolucion->detalles()->createMany($filas);
            $venta->update([
                'saldo' => (string) $saldo->restar($aDeuda),
                'devuelto' => (string) Dinero::de($venta->devuelto)->sumar($total),
            ]);

            if ($entradas !== []) {
                $this->stock->mover($venta->sucursal, TipoMovimiento::Devolucion, $usuario, $entradas, $venta, $motivo);
            }

            if (! $reembolso->esCero() && $metodo !== null) {
                $this->reembolsar($sesion, $metodo, $reembolso, $usuario, $venta);
            }

            if ($venta->comprobante()->exists()) {
                // Se informa a SUNAT aparte: el dinero y el stock no esperan su respuesta.
                $devolucion->update(['tramite' => TramiteDevolucion::Pendiente]);
                TramitarDevolucion::dispatch($devolucion->id)->afterCommit();
            }

            $this->auditor->registrar(AccionAuditada::VentaDevuelta, $usuario, $venta, $venta->nombre(), despues: [
                'motivo' => $motivo,
                'total' => (string) $total,
                'reembolso' => (string) $reembolso,
            ]);

            return $devolucion;
        }, attempts: 3);
    }

    private function reembolsar(?SesionCaja $sesion, MetodoPago $metodo, Dinero $monto, User $usuario, Venta $venta): void
    {
        if ($sesion === null) {
            throw new OperacionDeVentaInvalida('Abre una caja: el dinero devuelto debe salir de ella.');
        }

        $this->cajas->registrar($sesion, $metodo, TipoMovimientoCaja::Reembolso, Dinero::cero()->restar($monto), $usuario, $venta, "Devolución de {$venta->nombre()}");
    }

    /** Dinero del cliente que sigue en el negocio. */
    private function pagado(Venta $venta): Dinero
    {
        return Dinero::de((string) $venta->pagos()->sum('monto'))
            ->sumar(Dinero::de((string) $venta->abonos()->whereNull('anulado_at')->sharedLock()->sum('monto')))
            ->restar(Dinero::de((string) $venta->devoluciones()->sharedLock()->sum('reembolso')));
    }

    private static function valor(VentaDetalle $detalle, Cantidad $cantidad): Dinero
    {
        $proporcion = BigDecimal::of($detalle->total)->multipliedBy($cantidad->decimal());

        return Dinero::de($proporcion->dividedBy($detalle->cantidad, Dinero::DECIMALES, RoundingMode::HalfUp));
    }
}
