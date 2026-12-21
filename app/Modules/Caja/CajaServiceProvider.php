<?php

namespace App\Modules\Caja;

use App\Modules\Caja\Models\Caja;
use App\Modules\Configuracion\Models\Sucursal;
use Illuminate\Support\ServiceProvider;

class CajaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Sin una caja, la sucursal nueva no podría vender.
        Sucursal::created(function (Sucursal $sucursal): void {
            Caja::query()->create(['sucursal_id' => $sucursal->id, 'nombre' => 'Caja 1']);
        });
    }
}
