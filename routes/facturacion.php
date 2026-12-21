<?php

use App\Http\Middleware\ConservarAvisos;
use App\Modules\Facturacion\Http\Controllers\BandejaController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:'.Permiso::ComprobantesGestionar->value])->prefix('comprobantes')->name('comprobantes.')->group(function () {
    Route::get('/', [BandejaController::class, 'index'])->name('index');
    Route::get('{comprobante}/archivos/{tipo}', [BandejaController::class, 'archivo'])->whereIn('tipo', ['pdf', 'xml', 'cdr'])->middleware(ConservarAvisos::class)->name('archivo');

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('resumen', [BandejaController::class, 'resumen'])->name('resumen');
        Route::post('devoluciones/{devolucion}/nota', [BandejaController::class, 'nota'])->name('nota');
        Route::post('{comprobante}/reintentar', [BandejaController::class, 'reintentar'])->name('reintentar');
        Route::post('{comprobante}/enviar', [BandejaController::class, 'enviar'])->name('enviar');
        Route::post('{comprobante}/consultar', [BandejaController::class, 'consultar'])->name('consultar');
    });
});
