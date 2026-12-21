<?php

use App\Http\Middleware\ConservarAvisos;
use App\Modules\Importacion\Http\Controllers\ImportacionController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

foreach (['productos' => Permiso::ProductosGestionar, 'clientes' => Permiso::ClientesGestionar] as $tipo => $permiso) {
    Route::middleware(['auth', "can:{$permiso->value}"])->prefix("{$tipo}/importar")->name("{$tipo}.importar.")->group(function () use ($tipo) {
        Route::get('plantilla', [ImportacionController::class, 'plantilla'])->defaults('tipo', $tipo)->middleware(ConservarAvisos::class)->name('plantilla');
        Route::post('revisar', [ImportacionController::class, 'revisar'])->defaults('tipo', $tipo)->middleware(['throttle:30,1', ConservarAvisos::class])->name('revisar');
        Route::post('/', [ImportacionController::class, 'cargar'])->defaults('tipo', $tipo)->middleware('throttle:10,1')->name('cargar');
    });
}
