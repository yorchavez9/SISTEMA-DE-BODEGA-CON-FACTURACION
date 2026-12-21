<?php

namespace App\Modules\Facturacion;

use App\Modules\Facturacion\Console\ProcesarFacturacionCommand;
use Illuminate\Support\ServiceProvider;

class FacturacionServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([ProcesarFacturacionCommand::class]);
    }
}
