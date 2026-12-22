<?php

namespace App\Modules\Facturacion\Jobs;

use App\Modules\Facturacion\Services\SeguirGuia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Un paso de una guía de remisión. Ejecutarlo de más no hace daño: el paso se reserva antes. */
class ProcesarGuia implements ShouldQueue
{
    use Queueable;

    /** Los reintentos se programan en la base de datos, no en la cola. */
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(private readonly int $guiaId) {}

    public function handle(SeguirGuia $servicio): void
    {
        $servicio->procesar($this->guiaId);
    }
}
