<?php

namespace App\Console\Commands;

use App\Support\Respaldo\Respaldo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;

#[Signature('respaldo:crear')]
#[Description('Guarda una copia de la base de datos y de los archivos')]
class CrearRespaldoCommand extends Command
{
    public function handle(Respaldo $respaldo): int
    {
        $ruta = $respaldo->crear();
        $this->info("Copia creada: {$ruta} (".Number::fileSize(File::size($ruta), 1).')');

        return self::SUCCESS;
    }
}
