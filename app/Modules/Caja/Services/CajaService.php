<?php

namespace App\Modules\Caja\Services;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Exceptions\OperacionDeCajaInvalida;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dinero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Único lugar que abre cajas y registra el dinero que entra o sale. */
class CajaService
{
    public function __construct(private readonly Auditor $auditor) {}

    /** La caja que el usuario tiene abierta en la sucursal. */
    public function abierta(User $usuario, Sucursal $sucursal): ?SesionCaja
    {
        return SesionCaja::query()->with('caja')
            ->where('user_id', $usuario->id)
            ->whereNull('cerrada_at')
            ->whereRelation('caja', 'sucursal_id', $sucursal->id)
            ->first();
    }

    public function exigir(User $usuario, Sucursal $sucursal): SesionCaja
    {
        return $this->abierta($usuario, $sucursal)
            ?? throw new OperacionDeCajaInvalida('Abre tu caja antes de continuar.');
    }

    public function abrir(User $usuario, Caja $caja, Dinero $monto): SesionCaja
    {
        try {
            return DB::transaction(function () use ($usuario, $caja, $monto): SesionCaja {
                // Dos aperturas simultáneas del mismo usuario esperan aquí.
                User::query()->lockForUpdate()->findOrFail($usuario->id);

                if ($this->abierta($usuario, $caja->sucursal) !== null) {
                    throw new OperacionDeCajaInvalida('Ya tienes una caja abierta en esta sucursal.');
                }

                if (! $caja->activa) {
                    throw new OperacionDeCajaInvalida("{$caja->nombre} está desactivada.");
                }

                $sesion = SesionCaja::create([
                    'caja_id' => $caja->id,
                    'user_id' => $usuario->id,
                    'monto_apertura' => (string) $monto,
                    'abierta_at' => now(),
                ]);
                $this->auditor->registrar(AccionAuditada::CajaAbierta, $usuario, $sesion, $caja->nombre, despues: ['monto_apertura' => (string) $monto]);

                return $sesion;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw new OperacionDeCajaInvalida("{$caja->nombre} ya está abierta por otra persona.");
        }
    }

    /**
     * Primer paso de toda operación con dinero: nadie cierra la caja mientras
     * tanto. Debe llamarse dentro de la transacción.
     */
    public function bloquear(SesionCaja $sesion): SesionCaja
    {
        $sesion = SesionCaja::query()->lockForUpdate()->findOrFail($sesion->id);

        if ($sesion->cerrada_at !== null) {
            throw new OperacionDeCajaInvalida('Esta caja ya se cerró. Abre una nueva para continuar.');
        }

        return $sesion;
    }

    /** @param  Dinero  $monto  Negativo si sale. La sesión ya debe estar bloqueada. */
    public function registrar(SesionCaja $sesion, MetodoPago $metodo, TipoMovimientoCaja $tipo, Dinero $monto, User $usuario, Model $origen, string $concepto): void
    {
        if ($monto->esNegativo() && $metodo->tipo === TipoMetodoPago::Efectivo && $this->efectivo($sesion)->sumar($monto)->esNegativo()) {
            throw new OperacionDeCajaInvalida('No hay suficiente efectivo en la caja.');
        }

        $sesion->movimientos()->create([
            'metodo_pago_id' => $metodo->id,
            'user_id' => $usuario->id,
            'tipo' => $tipo,
            'monto' => (string) $monto,
            'origen_tipo' => Str::snake(class_basename($origen)),
            'origen_id' => $origen->getKey(),
            'concepto' => Str::limit($concepto, 250, ''),
        ]);
    }

    /** Efectivo que debe haber ahora en la caja. */
    public function efectivo(SesionCaja $sesion): Dinero
    {
        // Lectura con bloqueo: ve lo confirmado por otros aunque la transacción ya hubiera empezado.
        $movido = $sesion->movimientos()->whereRelation('metodo', 'tipo', TipoMetodoPago::Efectivo)->sharedLock()->sum('monto');

        return Dinero::de($sesion->monto_apertura)->sumar(Dinero::de((string) $movido));
    }
}
