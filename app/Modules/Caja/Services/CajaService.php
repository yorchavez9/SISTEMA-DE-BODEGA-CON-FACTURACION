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
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Único lugar que abre y cierra cajas y registra el dinero que entra o sale. */
class CajaService
{
    /** Billetes y monedas que se cuentan al cerrar. */
    public const array DENOMINACIONES = ['200', '100', '50', '20', '10', '5', '2', '1', '0.50', '0.20', '0.10'];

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

    /** @return list<array{id: int, nombre: string, ocupada_por: string|null, al_cerrar: string|null}> */
    public function disponibles(Sucursal $sucursal): array
    {
        return array_values(Caja::query()
            ->with('abierta.usuario')->where('sucursal_id', $sucursal->id)->where('activa', true)->orderBy('id')->get()
            ->map(fn (Caja $caja): array => [
                'id' => $caja->id,
                'nombre' => $caja->nombre,
                'ocupada_por' => $caja->abierta?->usuario->name,
                'al_cerrar' => $this->alCerrar($caja),
            ])
            ->all());
    }

    /** Lo que se contó en el último cierre: con eso debería empezar la siguiente apertura. */
    public function alCerrar(Caja $caja): ?string
    {
        $contado = SesionCaja::query()->where('caja_id', $caja->id)->whereNotNull('cerrada_at')->latest('cerrada_at')->latest('id')->value('efectivo_contado');

        return $contado === null ? null : (string) Dinero::de((string) $contado);
    }

    /**
     * Empezar con otro monto que el contado al cerrar exige explicar por qué: si
     * el cajón no se vació, declarar menos deja un sobrante que alguien podría llevarse.
     */
    public function abrir(User $usuario, Caja $caja, Dinero $monto, ?string $motivo = null): SesionCaja
    {
        $anterior = $this->alCerrar($caja);
        $motivo = trim((string) $motivo);

        if ($anterior !== null && ! $monto->esIgualA(Dinero::de($anterior)) && $motivo === '') {
            throw ValidationException::withMessages([
                'motivo' => "Al cerrar se contaron S/ {$anterior}. Si empiezas con otro monto, explica por qué.",
            ]);
        }

        try {
            return DB::transaction(function () use ($usuario, $caja, $monto, $anterior, $motivo): SesionCaja {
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
                $this->auditor->registrar(AccionAuditada::CajaAbierta, $usuario, $sesion, $caja->nombre,
                    antes: $anterior === null ? [] : ['efectivo_al_cerrar_antes' => $anterior],
                    despues: ['monto_apertura' => (string) $monto] + ($motivo === '' ? [] : ['motivo' => $motivo]));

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
    public function registrar(SesionCaja $sesion, MetodoPago $metodo, TipoMovimientoCaja $tipo, Dinero $monto, User $usuario, ?Model $origen, string $concepto): void
    {
        if ($monto->esNegativo() && $metodo->tipo === TipoMetodoPago::Efectivo && $this->efectivo($sesion)->sumar($monto)->esNegativo()) {
            throw new OperacionDeCajaInvalida('No hay suficiente efectivo en la caja.');
        }

        $sesion->movimientos()->create([
            'metodo_pago_id' => $metodo->id,
            'user_id' => $usuario->id,
            'tipo' => $tipo,
            'monto' => (string) $monto,
            'origen_tipo' => $origen === null ? null : Str::snake(class_basename($origen)),
            'origen_id' => $origen?->getKey(),
            'concepto' => Str::limit($concepto, 250, ''),
        ]);
    }

    /** Ingreso o egreso de efectivo que no viene de una venta. */
    public function mover(User $usuario, SesionCaja $sesion, TipoMovimientoCaja $tipo, Dinero $monto, string $concepto): void
    {
        $efectivo = MetodoPago::query()->where('tipo', TipoMetodoPago::Efectivo)->orderByDesc('activo')->orderBy('id')->first()
            ?? throw new OperacionDeCajaInvalida('Crea un método de pago en efectivo en Configuración, Cobro.');

        DB::transaction(function () use ($usuario, $sesion, $tipo, $monto, $concepto, $efectivo): void {
            $sesion = $this->bloquear($sesion);
            $this->registrar($sesion, $efectivo, $tipo, $tipo === TipoMovimientoCaja::Egreso ? Dinero::cero()->restar($monto) : $monto, $usuario, null, $concepto);
            $this->auditor->registrar(AccionAuditada::CajaMovida, $usuario, $sesion, $concepto, despues: ['tipo' => $tipo->etiqueta(), 'monto' => (string) $monto]);
        }, attempts: 3);
    }

    /**
     * Compara lo contado con lo registrado. Si no coincide exige un motivo, sin
     * decir cuánto falta o sobra: quien cuenta no debe ajustar el conteo.
     *
     * @param  array<string, int>  $conteo  Cantidad por denominación.
     */
    public function cerrar(User $usuario, SesionCaja $sesion, array $conteo, ?string $motivo): SesionCaja
    {
        return DB::transaction(function () use ($usuario, $sesion, $conteo, $motivo): SesionCaja {
            $sesion = $this->bloquear($sesion);
            $esperado = $this->efectivo($sesion);
            $contado = Dinero::cero();

            foreach ($conteo as $denominacion => $cantidad) {
                $contado = $contado->sumar(Dinero::de(BigDecimal::of((string) $denominacion)->multipliedBy($cantidad)));
            }

            $diferencia = $contado->restar($esperado);

            if (! $diferencia->esCero() && blank($motivo)) {
                throw ValidationException::withMessages([
                    'motivo' => 'El conteo no coincide con lo registrado. Vuelve a contar o explica la diferencia para cerrar.',
                ]);
            }

            $sesion->forceFill([
                'cerrada_at' => now(),
                'user_cierra_id' => $usuario->id,
                'efectivo_esperado' => (string) $esperado,
                'efectivo_contado' => (string) $contado,
                'diferencia' => (string) $diferencia,
                'arqueo' => $conteo,
                'motivo_diferencia' => $diferencia->esCero() ? null : $motivo,
            ])->save();
            $this->auditor->registrar(AccionAuditada::CajaCerrada, $usuario, $sesion, $sesion->caja->nombre, despues: [
                'esperado' => (string) $esperado,
                'contado' => (string) $contado,
                'diferencia' => (string) $diferencia,
            ]);

            return $sesion;
        }, attempts: 3);
    }

    /** Efectivo que debe haber ahora en la caja. */
    public function efectivo(SesionCaja $sesion): Dinero
    {
        // Lectura con bloqueo: ve lo confirmado por otros aunque la transacción ya hubiera empezado.
        $movido = $sesion->movimientos()->whereRelation('metodo', 'tipo', TipoMetodoPago::Efectivo)->sharedLock()->sum('monto');

        return Dinero::de($sesion->monto_apertura)->sumar(Dinero::de((string) $movido));
    }
}
