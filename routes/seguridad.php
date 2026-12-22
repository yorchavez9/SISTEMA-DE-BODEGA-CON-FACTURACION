<?php

use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Http\Controllers\ActividadController;
use App\Modules\Seguridad\Http\Controllers\PrimerAccesoController;
use App\Modules\Seguridad\Http\Controllers\RolController;
use App\Modules\Seguridad\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

// Solo mientras el sistema no tiene ningún usuario: crea al administrador principal.
Route::middleware('guest')->group(function () {
    Route::get('registro', [PrimerAccesoController::class, 'create'])->name('registro');
    Route::post('registro', [PrimerAccesoController::class, 'store'])->name('registro.store')->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::resource('usuarios', UsuarioController::class)
        ->only(['index', 'store', 'update'])
        ->middleware('can:'.Permiso::UsuariosGestionar->value);

    Route::resource('roles', RolController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['roles' => 'rol'])
        ->middleware('can:'.Permiso::RolesGestionar->value);

    Route::get('actividad', ActividadController::class)
        ->name('actividad.index')
        ->middleware('can:'.Permiso::ActividadVer->value);
});
