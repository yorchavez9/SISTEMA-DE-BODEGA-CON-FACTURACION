<?php

use App\Http\Middleware\ConservarAvisos;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Terceros\Http\Controllers\ClienteController;
use App\Modules\Terceros\Http\Controllers\ConsultaDocumentoController;
use App\Modules\Terceros\Http\Controllers\ProveedorController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::middleware('can:'.Permiso::ClientesGestionar->value)->group(function () {
        Route::get('clientes', [ClienteController::class, 'index'])->name('clientes.index');
        Route::post('clientes', [ClienteController::class, 'store'])->name('clientes.store');
        Route::put('clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
        Route::post('clientes/consultar', ConsultaDocumentoController::class)
            ->defaults('registro', 'clientes')->middleware([ConservarAvisos::class, 'throttle:consultas'])->name('clientes.consultar');
    });

    Route::middleware('can:'.Permiso::ProveedoresGestionar->value)->group(function () {
        Route::get('proveedores', [ProveedorController::class, 'index'])->name('proveedores.index');
        Route::post('proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
        Route::put('proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('proveedores.update');
        Route::post('proveedores/consultar', ConsultaDocumentoController::class)
            ->defaults('registro', 'proveedores')->middleware([ConservarAvisos::class, 'throttle:consultas'])->name('proveedores.consultar');
    });
});
