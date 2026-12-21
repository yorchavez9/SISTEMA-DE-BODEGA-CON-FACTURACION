<?php

use App\Modules\Configuracion\Http\Controllers\CobroController;
use App\Modules\Configuracion\Http\Controllers\ComprobanteController;
use App\Modules\Configuracion\Http\Controllers\ConexionController;
use App\Modules\Configuracion\Http\Controllers\EmpresaController;
use App\Modules\Configuracion\Http\Controllers\SucursalController;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::put('sucursal-activa', [SucursalController::class, 'activar'])->name('sucursal-activa.update');
    Route::get('empresa/logo', [EmpresaController::class, 'logo'])->name('configuracion.logo');

    Route::prefix('configuracion')->name('configuracion.')->middleware('can:'.Permiso::ConfiguracionGestionar->value)->group(function () {
        Route::get('empresa', [EmpresaController::class, 'edit'])->name('empresa.edit');
        Route::put('empresa', [EmpresaController::class, 'update'])->name('empresa.update');
        Route::post('empresa/logo', [EmpresaController::class, 'guardarLogo'])->name('empresa.logo');

        Route::get('sucursales', [SucursalController::class, 'index'])->name('sucursales.index');
        Route::post('sucursales', [SucursalController::class, 'store'])->name('sucursales.store');
        Route::put('sucursales/{sucursal}', [SucursalController::class, 'update'])->name('sucursales.update');

        Route::get('comprobantes', [ComprobanteController::class, 'index'])->name('comprobantes.index');
        Route::put('tributacion', [ComprobanteController::class, 'tributacion'])->middleware('throttle:10,1')->name('tributacion.update');
        Route::put('boletas', [ComprobanteController::class, 'boletas'])->name('boletas.update');
        Route::post('series', [ComprobanteController::class, 'crearSerie'])->name('series.store');
        Route::post('series/sincronizar', [ComprobanteController::class, 'sincronizarSeries'])->middleware('throttle:10,1')->name('series.sincronizar');
        Route::put('series/{serie}', [ComprobanteController::class, 'actualizarSerie'])->name('series.update');

        Route::get('cobro', [CobroController::class, 'index'])->name('cobro.index');
        Route::post('metodos-pago', [CobroController::class, 'crearMetodo'])->name('metodos.store');
        Route::put('metodos-pago/{metodo}', [CobroController::class, 'actualizarMetodo'])->name('metodos.update');
        Route::put('descuentos', [CobroController::class, 'descuentos'])->name('descuentos.update');
        Route::put('impresion', [CobroController::class, 'impresion'])->name('impresion.update');
        Route::put('avisos', [CobroController::class, 'avisos'])->name('avisos.update');
    });

    Route::prefix('configuracion/conexiones')->name('conexiones.')->middleware('can:'.Permiso::ConexionesGestionar->value)->group(function () {
        Route::get('/', [ConexionController::class, 'index'])->name('index');
        Route::put('facturacion', [ConexionController::class, 'facturacion'])->name('facturacion.update');
        Route::put('documentos', [ConexionController::class, 'documentos'])->name('documentos.update');

        Route::middleware('throttle:10,1')->group(function () {
            Route::post('facturacion/probar', [ConexionController::class, 'probarFacturacion'])->name('facturacion.probar');
            Route::post('documentos/probar', [ConexionController::class, 'probarDocumentos'])->name('documentos.probar');
        });
    });
});
