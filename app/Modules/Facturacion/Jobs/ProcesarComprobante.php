<?php

namespace App\Modules\Facturacion\Jobs;

use App\Modules\Facturacion\Services\EmisorElectronico;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Un paso de un comprobante. Ejecutarlo de más no hace daño: el paso se reserva antes. */
class ProcesarComprobante implements ShouldQueue
{
    use Queueable;

    /** Los reintentos se programan en la base de datos, no en la cola. */
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(private readonly int $comprobanteId) {}

    public function handle(EmisorElectronico $servicio): void
    {
        $servicio->procesar($this->comprobanteId);
    }
}
