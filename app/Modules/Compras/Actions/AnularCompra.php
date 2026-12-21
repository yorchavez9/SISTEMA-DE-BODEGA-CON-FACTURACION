<?php

namespace App\Modules\Compras\Actions;

use App\Models\User;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Compras\Exceptions\OperacionDeCompraInvalida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;

/** Retira la mercadería al costo con que entró. Exige que quede stock suficiente. */
class AnularCompra
{
    public function __construct(
        private readonly StockService $stock,
        private readonly PagarCompra $pagos,
        private readonly CajaService $cajas,
        private readonly Auditor $auditor,
    ) {}

    public function ejecutar(User $usuario, Compra $compra, string $motivo): void
    {
        // Solo al contado: al crédito, los pagos se anulan antes y por separado.
        $pagoDeCaja = $compra->pagos()->whereNull('anulado_at')->whereNotNull('sesion_caja_id')->first();
        $sesion = $compra->condicion === CondicionPago::Contado && $pagoDeCaja !== null
            ? $this->pagos->cajaDeRetorno($usuario, $pagoDeCaja)
            : null;

        DB::transaction(function () use ($usuario, $compra, $motivo, $sesion): void {
            if ($sesion !== null) {
                $this->cajas->bloquear($sesion);
            }

            $compra = Compra::query()->lockForUpdate()->findOrFail($compra->id);

            if (! $compra->vigente) {
                throw new OperacionDeCompraInvalida('Esta compra ya estaba anulada.');
            }

            $pagos = $compra->pagos()->whereNull('anulado_at')->get();

            if ($compra->condicion === CondicionPago::Credito && $pagos->isNotEmpty()) {
                throw new OperacionDeCompraInvalida('Esta compra tiene pagos. Anúlalos primero.');
            }

            // Al contado, el pago nació con la compra y se anula con ella.
            foreach ($pagos as $pago) {
                $this->pagos->anular($usuario, $pago);
            }

            $salidas = [];

            foreach ($compra->detalles()->with('producto.unidad')->get() as $detalle) {
                $salidas[] = new LineaStock($detalle->producto, $detalle->unidades()->negada(), $detalle->costo_unitario);
            }

            $this->stock->mover($compra->sucursal, TipoMovimiento::CompraAnulada, $usuario, $salidas, $compra, $motivo);

            $compra->refresh()->forceFill([
                'vigente' => null,
                'saldo' => '0.00',
                'anulada_at' => now(),
                'user_anula_id' => $usuario->id,
                'motivo_anulacion' => $motivo,
            ])->save();
            $this->auditor->registrar(AccionAuditada::CompraAnulada, $usuario, $compra, $compra->documento(), despues: ['motivo' => $motivo, 'total' => $compra->total]);
        }, attempts: 3);
    }
}
