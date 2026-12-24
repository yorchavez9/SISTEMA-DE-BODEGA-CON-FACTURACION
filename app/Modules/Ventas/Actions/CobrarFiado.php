<?php

namespace App\Modules\Ventas\Actions;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Abono;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use Illuminate\Support\Facades\DB;

class CobrarFiado
{
    public function __construct(private readonly CajaService $cajas, private readonly Auditor $auditor) {}

    /** Reparte el abono entre las deudas del cliente, de la más antigua a la más nueva. */
    public function abonar(User $usuario, Sucursal $sucursal, Cliente $cliente, Dinero $monto, MetodoPago $metodo, ?string $referencia): void
    {
        $sesion = $this->cajas->exigir($usuario, $sucursal);

        DB::transaction(function () use ($usuario, $sesion, $cliente, $monto, $metodo, $referencia): void {
            $sesion = $this->cajas->bloquear($sesion);
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            $ventas = Venta::query()->where('cliente_id', $cliente->id)->where('saldo', '>', 0)->orderBy('id')->lockForUpdate()->get();
            $deuda = $ventas->reduce(fn (Dinero $suma, Venta $venta): Dinero => $suma->sumar(Dinero::de($venta->saldo)), Dinero::cero());

            if ($monto->esMayorQue($deuda)) {
                throw new OperacionDeVentaInvalida("El abono supera la deuda: S/ {$deuda}.");
            }

            $resta = $monto;

            foreach ($ventas as $venta) {
                if ($resta->esCero()) {
                    break;
                }

                $saldo = Dinero::de($venta->saldo);
                $parte = $resta->esMayorQue($saldo) ? $saldo : $resta;
                $abono = $venta->abonos()->create([
                    'metodo_pago_id' => $metodo->id,
                    'sesion_caja_id' => $sesion->id,
                    'user_id' => $usuario->id,
                    'monto' => (string) $parte,
                    'referencia' => $referencia,
                ]);
                $venta->update(['saldo' => (string) $saldo->restar($parte)]);
                $this->cajas->registrar($sesion, $metodo, TipoMovimientoCaja::Abono, $parte, $usuario, $abono, "{$cliente->nombre}, {$venta->nombre()}");
                $resta = $resta->restar($parte);
            }

            $this->auditor->registrar(AccionAuditada::AbonoRegistrado, $usuario, $cliente, $cliente->nombre, despues: ['monto' => (string) $monto]);
        }, attempts: 3);
    }

    /** Corrige un abono mal registrado: el dinero sale de la caja de quien lo anula. */
    public function anular(User $usuario, Sucursal $sucursal, Abono $abono): void
    {
        // El dinero entró en la caja de una sucursal: solo desde ella se devuelve.
        $cobradoEn = SesionCaja::query()->whereKey($abono->sesion_caja_id)
            ->join('cajas', 'cajas.id', '=', 'sesiones_caja.caja_id')->value('cajas.sucursal_id');

        if ((int) $cobradoEn !== $sucursal->id) {
            throw new OperacionDeVentaInvalida('Este abono se cobró en otra sucursal: anúlalo desde allí.');
        }

        $sesion = $this->cajas->exigir($usuario, $sucursal);

        DB::transaction(function () use ($usuario, $sesion, $abono): void {
            $sesion = $this->cajas->bloquear($sesion);
            $venta = Venta::query()->lockForUpdate()->findOrFail($abono->venta_id);
            $abono = Abono::query()->lockForUpdate()->findOrFail($abono->id);

            if ($abono->anulado_at !== null) {
                throw new OperacionDeVentaInvalida('Este abono ya estaba anulado.');
            }

            if (! Dinero::de($venta->devuelto)->esCero()) {
                throw new OperacionDeVentaInvalida('Esta venta tiene devoluciones: el abono ya no se puede anular.');
            }

            $monto = Dinero::de($abono->monto);
            $abono->forceFill(['anulado_at' => now(), 'user_anula_id' => $usuario->id])->save();
            $venta->update(['saldo' => (string) Dinero::de($venta->saldo)->sumar($monto)]);
            $this->cajas->registrar($sesion, $abono->metodo, TipoMovimientoCaja::AbonoAnulado, Dinero::cero()->restar($monto), $usuario, $abono, "Abono anulado de {$venta->nombre()}");
            $this->auditor->registrar(AccionAuditada::AbonoAnulado, $usuario, $abono, $venta->nombre(), antes: ['monto' => $abono->monto]);
        }, attempts: 3);
    }
}
