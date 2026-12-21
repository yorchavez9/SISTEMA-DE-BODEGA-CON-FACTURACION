<?php

namespace App\Modules\Compras\Actions;

use App\Models\User;
use App\Modules\Compras\Exceptions\OperacionDeCompraInvalida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Models\PagoProveedor;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dinero;
use Illuminate\Support\Facades\DB;

class PagarCompra
{
    public function __construct(private readonly Auditor $auditor) {}

    public function pagar(User $usuario, Compra $compra, Dinero $monto, int $metodo, ?string $referencia): PagoProveedor
    {
        return DB::transaction(function () use ($usuario, $compra, $monto, $metodo, $referencia): PagoProveedor {
            $compra = Compra::query()->lockForUpdate()->findOrFail($compra->id);
            $saldo = Dinero::de($compra->saldo);

            if (! $compra->vigente) {
                throw new OperacionDeCompraInvalida('Esta compra está anulada.');
            }

            if ($monto->esMayorQue($saldo)) {
                throw new OperacionDeCompraInvalida("El pago supera lo que se debe: S/ {$saldo}.");
            }

            $pago = $compra->pagos()->create([
                'metodo_pago_id' => $metodo,
                'user_id' => $usuario->id,
                'monto' => (string) $monto,
                'referencia' => $referencia,
            ]);
            $compra->update(['saldo' => (string) $saldo->restar($monto)]);
            $this->auditor->registrar(AccionAuditada::PagoProveedorRegistrado, $usuario, $pago, $compra->documento(), despues: ['monto' => (string) $monto]);

            return $pago;
        }, attempts: 3);
    }

    public function anular(User $usuario, PagoProveedor $pago): void
    {
        DB::transaction(function () use ($usuario, $pago): void {
            // Se bloquea primero la compra, en el mismo orden que al pagar.
            $compra = Compra::query()->lockForUpdate()->findOrFail($pago->compra_id);
            $pago = PagoProveedor::query()->lockForUpdate()->findOrFail($pago->id);

            if ($pago->anulado_at !== null) {
                throw new OperacionDeCompraInvalida('Este pago ya estaba anulado.');
            }

            $pago->forceFill(['anulado_at' => now(), 'user_anula_id' => $usuario->id])->save();
            $compra->update(['saldo' => (string) Dinero::de($compra->saldo)->sumar(Dinero::de($pago->monto))]);
            $this->auditor->registrar(AccionAuditada::PagoProveedorAnulado, $usuario, $pago, $compra->documento(), antes: ['monto' => $pago->monto]);
        }, attempts: 3);
    }
}
