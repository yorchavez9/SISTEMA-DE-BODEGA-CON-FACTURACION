<?php

namespace App\Modules\Ventas\Actions;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Support\Facades\DB;

/** Corrige una deuda mal cargada. No mueve caja ni stock. */
class AnularDeudaAnterior
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ejecutar(User $usuario, Venta $venta): void
    {
        DB::transaction(function () use ($usuario, $venta): void {
            $venta = Venta::query()->lockForUpdate()->findOrFail($venta->id);

            if (! $venta->es_deuda_anterior || $venta->estado() === 'anulada') {
                throw new OperacionDeVentaInvalida('Esta deuda ya no se puede anular.');
            }

            if ($venta->abonos()->whereNull('anulado_at')->exists()) {
                throw new OperacionDeVentaInvalida('Esta deuda tiene abonos. Anúlalos primero.');
            }

            $this->auditor->registrar(AccionAuditada::DeudaAnteriorAnulada, $usuario, $venta, $venta->nombre(), antes: ['saldo' => $venta->saldo]);
            $venta->update(['saldo' => '0.00', 'devuelto' => $venta->total]);
        }, attempts: 3);
    }
}
