<?php

use App\Modules\Caja\CajaServiceProvider;
use App\Modules\Facturacion\FacturacionServiceProvider;
use App\Modules\Inventario\InventarioServiceProvider;
use App\Modules\Seguridad\SeguridadServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    SeguridadServiceProvider::class,
    InventarioServiceProvider::class,
    CajaServiceProvider::class,
    FacturacionServiceProvider::class,
];
