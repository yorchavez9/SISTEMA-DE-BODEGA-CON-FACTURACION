<?php

use App\Http\Middleware\ConservarAvisos;
use App\Modules\Catalogo\Http\Controllers\CategoriaController;
use App\Modules\Catalogo\Http\Controllers\ProductoController;
use App\Modules\Inventario\Http\Controllers\InventarioController;
use App\Modules\Inventario\Http\Controllers\TransferenciaController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::middleware('can:'.Permiso::ProductosVer->value)->group(function () {
        Route::get('productos', [ProductoController::class, 'index'])->name('productos.index');
        Route::get('productos/buscar', [ProductoController::class, 'buscar'])->middleware(ConservarAvisos::class)->name('productos.buscar');
    });

    Route::middleware('can:'.Permiso::ProductosGestionar->value)->group(function () {
        Route::post('productos', [ProductoController::class, 'store'])->name('productos.store');
        Route::put('productos/{producto}', [ProductoController::class, 'update'])->name('productos.update');

        Route::get('categorias', [CategoriaController::class, 'index'])->name('categorias.index');
        Route::post('categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::put('categorias/{categoria}', [CategoriaController::class, 'update'])->name('categorias.update');
        Route::post('marcas', [CategoriaController::class, 'crearMarca'])->name('marcas.store');
        Route::put('marcas/{marca}', [CategoriaController::class, 'actualizarMarca'])->name('marcas.update');
    });

    Route::middleware('can:'.Permiso::InventarioVer->value)->group(function () {
        Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::get('inventario/{producto}/kardex', [InventarioController::class, 'kardex'])->name('inventario.kardex');
    });

    Route::middleware('can:'.Permiso::InventarioMover->value)->group(function () {
        Route::post('inventario/{producto}/movimientos', [InventarioController::class, 'mover'])->name('inventario.mover');
        Route::put('inventario/{producto}/limites', [InventarioController::class, 'limites'])->name('inventario.limites');
    });

    Route::middleware('can:'.Permiso::TransferenciasGestionar->value)->group(function () {
        Route::get('transferencias', [TransferenciaController::class, 'index'])->name('transferencias.index');
        Route::post('transferencias', [TransferenciaController::class, 'store'])->name('transferencias.store');
        Route::post('transferencias/{transferencia}/recibir', [TransferenciaController::class, 'recibir'])->name('transferencias.recibir');
        Route::post('transferencias/{transferencia}/anular', [TransferenciaController::class, 'anular'])->name('transferencias.anular');
    });
});
