<?php

namespace App\Jobs;

use App\Support\EstadoCola;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Es único para que no se acumulen copias mientras el worker está detenido.
 */
class RegistrarLatidoCola implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(EstadoCola $estado): void
    {
        $estado->registrarLatido();
    }
}
