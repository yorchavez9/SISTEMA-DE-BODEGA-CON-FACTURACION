<?php

namespace App\Console\Commands;

use App\Support\Respaldo\Respaldo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('respaldo:restaurar {archivo : Ruta del zip} {base : Base de datos nueva o vacía} {carpeta : Carpeta nueva para los archivos}')]
#[Description('Restaura una copia sin tocar los datos actuales')]
class RestaurarRespaldoCommand extends Command
{
    public function handle(Respaldo $respaldo): int
    {
        $base = (string) $this->argument('base');
        $carpeta = (string) $this->argument('carpeta');
        $respaldo->restaurar((string) $this->argument('archivo'), $base, $carpeta);

        $this->info("Base restaurada en {$base} y archivos en {$carpeta}/archivos.");
        $this->line('Para usarla sigue docs/RESPALDOS.md.');

        return self::SUCCESS;
    }
}
