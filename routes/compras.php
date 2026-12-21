<?php

use App\Modules\Compras\Http\Controllers\CompraController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:'.Permiso::ComprasGestionar->value])->prefix('compras')->name('compras.')->group(function () {
    Route::get('/', [CompraController::class, 'index'])->name('index');
    Route::post('/', [CompraController::class, 'store'])->name('store');
    Route::post('{compra}/anular', [CompraController::class, 'anular'])->name('anular');
    Route::post('{compra}/pagos', [CompraController::class, 'pagar'])->name('pagar');
    Route::post('pagos/{pago}/anular', [CompraController::class, 'anularPago'])->name('pagos.anular');
});
