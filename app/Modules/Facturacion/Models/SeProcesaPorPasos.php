<?php

namespace App\Modules\Facturacion\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Trabajo que avanza por pasos en segundo plano. `proximo_intento_at` nulo
 * significa que no hay nada automático por hacer.
 *
 * @property int $id
 * @property int $intentos
 * @property CarbonImmutable|null $proximo_intento_at
 */
trait SeProcesaPorPasos
{
    /** Tiempo tras el que se da por interrumpido un paso que no terminó. */
    private const int MINUTOS_POR_PASO = 5;

    /** @param  Builder<self>  $consulta */
    public function scopePorProcesar(Builder $consulta): void
    {
        $consulta->where('proximo_intento_at', '<=', now());
    }

    /**
     * Reserva el paso para este proceso: si otro ya lo tomó, devuelve falso.
     *
     * @param  array<string, mixed>  $cambios
     */
    public function reclamar(array $cambios = []): bool
    {
        $tomadas = static::query()
            ->whereKey($this->id)
            ->where('estado', $this->getRawOriginal('estado'))
            ->where('proximo_intento_at', '<=', now())
            ->update([...$cambios, 'proximo_intento_at' => now()->addMinutes(self::MINUTOS_POR_PASO), 'intentos' => $this->intentos + 1]);

        if ($tomadas === 1) {
            $this->refresh();
        }

        return $tomadas === 1;
    }

    /** Reintentos de un envío que falló: 1, 5 y 15 minutos y luego cada hora. */
    public function reintentoTras(): CarbonImmutable
    {
        return CarbonImmutable::now()->addMinutes([1, 5, 15][$this->intentos - 1] ?? 60);
    }

    /** Consultas a SUNAT: 10 s, 30 s, 2 min, 10 min y luego cada hora. */
    public function consultaTras(): CarbonImmutable
    {
        return CarbonImmutable::now()->addSeconds([10, 30, 120, 600][$this->intentos] ?? 3600);
    }
}
