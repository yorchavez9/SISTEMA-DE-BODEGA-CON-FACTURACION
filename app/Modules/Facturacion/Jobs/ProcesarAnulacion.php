<?php

namespace App\Modules\Facturacion\Jobs;

use App\Modules\Facturacion\Services\Tramites;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Un paso de una anulación. */
class ProcesarAnulacion implements ShouldQueue
{
    use Queueable;

    /** Los reintentos se programan en la base de datos, no en la cola. */
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(private readonly int $anulacionId) {}

    public function handle(Tramites $servicio): void
    {
        $servicio->anulacion($this->anulacionId);
    }
}
