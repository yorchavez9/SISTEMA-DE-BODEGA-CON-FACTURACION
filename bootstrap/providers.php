<?php

use App\Modules\Seguridad\SeguridadServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    SeguridadServiceProvider::class,
];
