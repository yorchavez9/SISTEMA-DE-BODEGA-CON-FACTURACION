<?php

use App\Http\Middleware\ConservarAvisos;
use App\Modules\Reportes\Http\Controllers\AlertaController;
use App\Modules\Reportes\Http\Controllers\ReporteController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

// Cada alerta se calcula solo si el usuario puede abrir la página a la que lleva.
Route::get('alertas', AlertaController::class)->middleware(['auth', 'throttle:120,1', ConservarAvisos::class])->name('alertas');

Route::middleware(['auth', 'can:'.Permiso::ReportesVer->value])->prefix('reportes')->name('reportes.')->group(function () {
    Route::get('{tipo?}', [ReporteController::class, 'index'])->name('index');
    Route::get('{tipo}/excel', [ReporteController::class, 'exportar'])->middleware(['throttle:30,1', ConservarAvisos::class])->name('exportar');
});
