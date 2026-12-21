<?php

use App\Jobs\RegistrarLatidoCola;
use App\Modules\Facturacion\Models\ApiLog;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new RegistrarLatidoCola)->everyMinute();
Schedule::command('respaldo:crear')->dailyAt('02:00');
Schedule::command('inventario:verificar')->dailyAt('03:00');
Schedule::command('facturacion:procesar')->everyMinute()->withoutOverlapping(10);
Schedule::command('model:prune', ['--model' => [ApiLog::class]])->dailyAt('03:30');
