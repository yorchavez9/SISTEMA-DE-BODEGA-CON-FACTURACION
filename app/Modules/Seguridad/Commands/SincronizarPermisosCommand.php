<?php

namespace App\Modules\Seguridad\Commands;

use App\Modules\Seguridad\Actions\SincronizarPermisos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('seguridad:sincronizar')]
#[Description('Crea los roles base y los permisos nuevos. Se ejecuta en cada despliegue')]
class SincronizarPermisosCommand extends Command
{
    public function handle(SincronizarPermisos $accion): int
    {
        $accion->ejecutar();
        $this->info('Roles y permisos sincronizados.');

        return self::SUCCESS;
    }
}
