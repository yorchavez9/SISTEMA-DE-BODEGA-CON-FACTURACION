<?php

use App\Http\Middleware\EvitarDobleEnvio;
use App\Modules\Compras\Http\Controllers\CompraController;
use App\Modules\Compras\Http\Controllers\ConciliacionSireController;
use App\Modules\Compras\Http\Controllers\PedidoSugeridoController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:'.Permiso::ComprasGestionar->value])->prefix('compras')->name('compras.')->group(function () {
    Route::get('/', [CompraController::class, 'index'])->name('index');
    Route::get('sugerido', [PedidoSugeridoController::class, 'index'])->name('sugerido');
    Route::get('conciliar-sunat', [ConciliacionSireController::class, 'index'])->name('conciliar');
    Route::post('conciliar-sunat', [ConciliacionSireController::class, 'pedir'])->middleware('throttle:6,1')->name('conciliar.pedir');
    Route::get('sugerido/imprimir', [PedidoSugeridoController::class, 'imprimir'])->name('sugerido.imprimir');
    Route::post('/', [CompraController::class, 'store'])->middleware(EvitarDobleEnvio::class)->name('store');
    Route::post('{compra}/anular', [CompraController::class, 'anular'])->name('anular');
    Route::post('{compra}/sunat', [CompraController::class, 'validarSunat'])->middleware('throttle:20,1')->name('sunat');
    Route::post('{compra}/pagos', [CompraController::class, 'pagar'])->middleware(EvitarDobleEnvio::class)->name('pagar');
    Route::post('pagos/{pago}/anular', [CompraController::class, 'anularPago'])->name('pagos.anular');
});
