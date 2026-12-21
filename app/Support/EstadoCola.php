<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Último momento en que el worker procesó un trabajo de prueba.
 */
class EstadoCola
{
    private const string CLAVE = 'cola:latido';

    private const int MINUTOS_TOLERANCIA = 3;

    public function registrarLatido(): void
    {
        Cache::forever(self::CLAVE, now()->getTimestamp());
    }

    public function ultimoLatido(): ?CarbonImmutable
    {
        $marca = Cache::get(self::CLAVE);

        return is_numeric($marca)
            ? CarbonImmutable::createFromTimestamp((int) $marca, config()->string('app.timezone'))
            : null;
    }

    public function activa(): bool
    {
        return $this->ultimoLatido()?->isAfter(now()->subMinutes(self::MINUTOS_TOLERANCIA)) ?? false;
    }
}
