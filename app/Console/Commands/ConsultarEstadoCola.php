<?php

namespace App\Console\Commands;

use App\Support\EstadoCola;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cola:estado')]
#[Description('Indica si el worker de la cola está procesando trabajos')]
class ConsultarEstadoCola extends Command
{
    public function handle(EstadoCola $estado): int
    {
        $latido = $estado->ultimoLatido()?->format('d/m/Y H:i:s') ?? 'nunca';

        if ($estado->activa()) {
            $this->info("Cola activa. Último latido: {$latido}");

            return self::SUCCESS;
        }

        $this->error("Cola detenida. Último latido: {$latido}");

        return self::FAILURE;
    }
}
