<?php

namespace App\Modules\Inventario;

use App\Modules\Inventario\Commands\VerificarStockCommand;
use Illuminate\Support\ServiceProvider;

class InventarioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([VerificarStockCommand::class]);
    }
}
