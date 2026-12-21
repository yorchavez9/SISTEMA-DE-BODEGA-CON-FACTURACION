<?php

use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', InicioController::class)->name('dashboard');
});

require __DIR__.'/compras.php';
require __DIR__.'/configuracion.php';
require __DIR__.'/facturacion.php';
require __DIR__.'/importacion.php';
require __DIR__.'/inventario.php';
require __DIR__.'/reportes.php';
require __DIR__.'/seguridad.php';
require __DIR__.'/settings.php';
require __DIR__.'/terceros.php';
require __DIR__.'/ventas.php';
