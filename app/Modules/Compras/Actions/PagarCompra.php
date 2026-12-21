<?php

namespace App\Modules\Compras\Actions;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Compras\Exceptions\OperacionDeCompraInvalida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Models\PagoProveedor;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dinero;
use Illuminate\Support\Facades\DB;

class PagarCompra
{
    public function __construct(private readonly CajaService $cajas, private readonly Auditor $auditor) {}

    /** @param  SesionCaja|null  $sesion  Caja de la que sale el dinero, si sale de una. */
    public function pagar(User $usuario, Compra $compra, Dinero $monto, MetodoPago $metodo, ?string $referencia, ?SesionCaja $sesion = null): PagoProveedor
    {
        if ($sesion !== null && $metodo->tipo !== TipoMetodoPago::Efectivo) {
            throw new OperacionDeCompraInvalida('De la caja solo puede salir efectivo.');
        }

        return DB::transaction(function () use ($usuario, $compra, $monto, $metodo, $referencia, $sesion): PagoProveedor {
            $sesion = $sesion === null ? null : $this->cajas->bloquear($sesion);
            $compra = Compra::query()->lockForUpdate()->findOrFail($compra->id);
            $saldo = Dinero::de($compra->saldo);

            if (! $compra->vigente) {
                throw new OperacionDeCompraInvalida('Esta compra está anulada.');
            }

            if ($monto->esMayorQue($saldo)) {
                throw new OperacionDeCompraInvalida("El pago supera lo que se debe: S/ {$saldo}.");
            }

            $pago = $compra->pagos()->create([
                'metodo_pago_id' => $metodo->id,
                'sesion_caja_id' => $sesion?->id,
                'user_id' => $usuario->id,
                'monto' => (string) $monto,
                'referencia' => $referencia,
            ]);
            $compra->update(['saldo' => (string) $saldo->restar($monto)]);
            $this->auditor->registrar(AccionAuditada::PagoProveedorRegistrado, $usuario, $pago, $compra->documento(), despues: ['monto' => (string) $monto]);

            if ($sesion !== null) {
                $concepto = "{$compra->documento()} de {$compra->proveedor->nombre}";
                $this->cajas->registrar($sesion, $metodo, TipoMovimientoCaja::PagoProveedor, Dinero::cero()->restar($monto), $usuario, $pago, $concepto);
            }

            return $pago;
        }, attempts: 3);
    }

    public function anular(User $usuario, PagoProveedor $pago): void
    {
        $sesion = $this->cajaDeRetorno($usuario, $pago);

        DB::transaction(function () use ($usuario, $pago, $sesion): void {
            // En el mismo orden que al pagar: caja, compra y pago.
            $sesion = $sesion === null ? null : $this->cajas->bloquear($sesion);
            $compra = Compra::query()->lockForUpdate()->findOrFail($pago->compra_id);
            $pago = PagoProveedor::query()->lockForUpdate()->findOrFail($pago->id);

            if ($pago->anulado_at !== null) {
                throw new OperacionDeCompraInvalida('Este pago ya estaba anulado.');
            }

            $pago->forceFill(['anulado_at' => now(), 'user_anula_id' => $usuario->id])->save();
            $compra->update(['saldo' => (string) Dinero::de($compra->saldo)->sumar(Dinero::de($pago->monto))]);
            $this->auditor->registrar(AccionAuditada::PagoProveedorAnulado, $usuario, $pago, $compra->documento(), antes: ['monto' => $pago->monto]);

            if ($sesion !== null) {
                $this->cajas->registrar($sesion, $pago->metodo, TipoMovimientoCaja::PagoProveedorAnulado, Dinero::de($pago->monto), $usuario, $pago, "Pago anulado de {$compra->documento()}");
            }
        }, attempts: 3);
    }

    /** Si el dinero salió de una caja, vuelve a la de quien anula o, si no tiene, a la misma. */
    public function cajaDeRetorno(User $usuario, PagoProveedor $pago): ?SesionCaja
    {
        if ($pago->sesion === null) {
            return null;
        }

        return $this->cajas->abierta($usuario, $pago->compra->sucursal)
            ?? ($pago->sesion->cerrada_at === null
                ? $pago->sesion
                : throw new OperacionDeCompraInvalida('Abre tu caja: el dinero del pago debe volver a ella.'));
    }
}
