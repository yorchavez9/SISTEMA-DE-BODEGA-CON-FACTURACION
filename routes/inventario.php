<?php

use App\Http\Middleware\ConservarAvisos;
use App\Http\Middleware\EvitarDobleEnvio;
use App\Modules\Catalogo\Http\Controllers\CategoriaController;
use App\Modules\Catalogo\Http\Controllers\EtiquetaController;
use App\Modules\Catalogo\Http\Controllers\PrecioSucursalController;
use App\Modules\Catalogo\Http\Controllers\ProductoController;
use App\Modules\Catalogo\Http\Controllers\ProductoImagenController;
use App\Modules\Facturacion\Http\Controllers\GuiaRemisionController;
use App\Modules\Inventario\Http\Controllers\ConteoController;
use App\Modules\Inventario\Http\Controllers\InventarioController;
use App\Modules\Inventario\Http\Controllers\TransferenciaController;
use App\Modules\Inventario\Http\Controllers\VencimientoController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('productos/{producto}/imagen', [ProductoImagenController::class, 'ver'])->name('productos.imagen');

    Route::middleware('can:'.Permiso::ProductosVer->value)->group(function () {
        Route::get('productos', [ProductoController::class, 'index'])->name('productos.index');
        Route::get('productos/etiquetas', EtiquetaController::class)->middleware(ConservarAvisos::class)->name('productos.etiquetas');
        Route::get('productos/buscar', [ProductoController::class, 'buscar'])->middleware(ConservarAvisos::class)->name('productos.buscar');
    });

    Route::middleware('can:'.Permiso::ProductosGestionar->value)->group(function () {
        Route::post('productos', [ProductoController::class, 'store'])->name('productos.store');
        Route::put('productos/{producto}', [ProductoController::class, 'update'])->name('productos.update');
        Route::post('productos/{producto}/imagen', [ProductoImagenController::class, 'subir'])->middleware('throttle:60,1')->name('productos.imagen.subir');
        Route::delete('productos/{producto}/imagen', [ProductoImagenController::class, 'quitar'])->name('productos.imagen.quitar');
        Route::get('productos/{producto}/precios', [PrecioSucursalController::class, 'ver'])->name('productos.precios');
        Route::put('productos/{producto}/precios', [PrecioSucursalController::class, 'guardar'])->name('productos.precios.guardar');

        Route::get('categorias', [CategoriaController::class, 'index'])->name('categorias.index');
        Route::post('categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::put('categorias/{categoria}', [CategoriaController::class, 'update'])->name('categorias.update');
        Route::post('marcas', [CategoriaController::class, 'crearMarca'])->name('marcas.store');
        Route::put('marcas/{marca}', [CategoriaController::class, 'actualizarMarca'])->name('marcas.update');
    });

    Route::middleware('can:'.Permiso::InventarioVer->value)->group(function () {
        Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::get('vencimientos', [VencimientoController::class, 'index'])->name('vencimientos.index');
        Route::get('inventario/{producto}/kardex', [InventarioController::class, 'kardex'])->name('inventario.kardex');
    });

    Route::middleware('can:'.Permiso::InventarioMover->value)->group(function () {
        Route::post('inventario/{producto}/movimientos', [InventarioController::class, 'mover'])->middleware(EvitarDobleEnvio::class)->name('inventario.mover');
        Route::post('lotes/{lote}/baja', [VencimientoController::class, 'baja'])->name('lotes.baja');
        Route::get('conteos', [ConteoController::class, 'index'])->name('conteos.index');
        Route::post('conteos', [ConteoController::class, 'store'])->name('conteos.store');
        Route::get('conteos/{conteo}', [ConteoController::class, 'show'])->whereNumber('conteo')->name('conteos.show');
        Route::put('conteos/{conteo}/lineas', [ConteoController::class, 'anotar'])->whereNumber('conteo')->middleware(ConservarAvisos::class)->name('conteos.anotar');
        Route::post('conteos/{conteo}/aplicar', [ConteoController::class, 'aplicar'])->whereNumber('conteo')->name('conteos.aplicar');
        Route::post('conteos/{conteo}/cancelar', [ConteoController::class, 'cancelar'])->whereNumber('conteo')->name('conteos.cancelar');
        Route::put('inventario/{producto}/limites', [InventarioController::class, 'limites'])->name('inventario.limites');
    });

    Route::middleware('can:'.Permiso::TransferenciasGestionar->value)->group(function () {
        Route::get('transferencias', [TransferenciaController::class, 'index'])->name('transferencias.index');
        Route::post('transferencias', [TransferenciaController::class, 'store'])->middleware(EvitarDobleEnvio::class)->name('transferencias.store');
        Route::post('transferencias/{transferencia}/recibir', [TransferenciaController::class, 'recibir'])->name('transferencias.recibir');
        Route::post('transferencias/{transferencia}/anular', [TransferenciaController::class, 'anular'])->name('transferencias.anular');
        Route::get('transferencias/{transferencia}/guia', [GuiaRemisionController::class, 'ver'])->name('transferencias.guia');
        Route::post('transferencias/{transferencia}/guia', [GuiaRemisionController::class, 'emitir'])->middleware('throttle:20,1')->name('transferencias.guia.emitir');
        Route::put('guias/{guia}', [GuiaRemisionController::class, 'corregir'])->middleware('throttle:20,1')->name('guias.corregir');
        Route::post('guias/{guia}/consultar', [GuiaRemisionController::class, 'consultar'])->middleware('throttle:30,1')->name('guias.consultar');
        Route::get('guias/{guia}/pdf', [GuiaRemisionController::class, 'pdf'])->middleware('throttle:30,1')->name('guias.pdf');
    });
});
