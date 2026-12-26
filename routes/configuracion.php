<?php

use App\Modules\Configuracion\Http\Controllers\CobroController;
use App\Modules\Configuracion\Http\Controllers\ConexionController;
use App\Modules\Configuracion\Http\Controllers\ConfiguracionController;
use App\Modules\Configuracion\Http\Controllers\EmpresaController;
use App\Modules\Configuracion\Http\Controllers\FacturacionEmpresaController;
use App\Modules\Configuracion\Http\Controllers\MarcaController;
use App\Modules\Configuracion\Http\Controllers\SerieController;
use App\Modules\Configuracion\Http\Controllers\SucursalController;
use App\Modules\Configuracion\Http\Controllers\TributacionController;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Support\Facades\Route;

// Logo e ícono del sistema: el ingreso y la pestaña los muestran antes de iniciar sesión.
Route::get('marca/{tipo}', [MarcaController::class, 'ver'])->whereIn('tipo', Configuracion::IMAGENES_MARCA)->name('marca.ver');

Route::middleware('auth')->group(function () {
    Route::put('sucursal-activa', [SucursalController::class, 'activar'])->name('sucursal-activa.update');

    // La entrada a Configuración: lleva a la primera sección que la persona puede abrir.
    Route::get('configuracion', ConfiguracionController::class)->name('configuracion');

    Route::prefix('configuracion')->name('configuracion.')->middleware('can:'.Permiso::ConfiguracionGestionar->value)->group(function () {
        Route::get('empresas', [EmpresaController::class, 'index'])->name('empresas.index');
        Route::post('empresas', [EmpresaController::class, 'store'])->name('empresas.store');
        Route::post('empresas/reemplazar', [EmpresaController::class, 'reemplazar'])->middleware('throttle:5,1')->name('empresas.reemplazar');
        Route::get('empresas/{empresa}', [EmpresaController::class, 'show'])->name('empresas.show');
        Route::put('empresas/{empresa}', [EmpresaController::class, 'update'])->middleware('throttle:20,1')->name('empresas.update');
        Route::put('empresas/{empresa}/estado', [EmpresaController::class, 'estado'])->name('empresas.estado');
        Route::delete('empresas/{empresa}', [EmpresaController::class, 'destroy'])->name('empresas.destroy');
        Route::post('empresas/{empresa}/logo', [EmpresaController::class, 'guardarLogo'])->middleware('throttle:20,1')->name('empresas.logo');
        Route::get('empresas/{empresa}/logo', [EmpresaController::class, 'logo'])->name('empresas.logo.ver');

        Route::put('empresas/{empresa}/tributacion', [TributacionController::class, 'tributacion'])->middleware('throttle:10,1')->name('empresas.tributacion');
        Route::put('empresas/{empresa}/boletas', [TributacionController::class, 'boletas'])->name('empresas.boletas');
        Route::put('empresas/{empresa}/detracciones', [TributacionController::class, 'detracciones'])->name('empresas.detracciones');

        Route::post('empresas/{empresa}/series', [SerieController::class, 'store'])->middleware('throttle:30,1')->name('series.store');
        Route::post('empresas/{empresa}/series/sincronizar', [SerieController::class, 'sincronizar'])->middleware('throttle:10,1')->name('series.sincronizar');
        Route::post('empresas/{empresa}/series/importar', [SerieController::class, 'importar'])->middleware('throttle:10,1')->name('series.importar');
        Route::put('series/{serie}', [SerieController::class, 'update'])->middleware('throttle:30,1')->name('series.update');
        Route::delete('series/{serie}', [SerieController::class, 'destroy'])->middleware('throttle:30,1')->name('series.destroy');

        Route::get('sucursales', [SucursalController::class, 'index'])->name('sucursales.index');
        Route::post('sucursales', [SucursalController::class, 'store'])->middleware('throttle:30,1')->name('sucursales.store');
        Route::put('sucursales/{sucursal}', [SucursalController::class, 'update'])->middleware('throttle:30,1')->name('sucursales.update');
        Route::delete('sucursales/{sucursal}', [SucursalController::class, 'destroy'])->middleware('throttle:30,1')->name('sucursales.destroy');

        Route::get('cobro', [CobroController::class, 'index'])->name('cobro.index');
        Route::get('tickets', [CobroController::class, 'tickets'])->name('tickets');
        Route::get('fiados', [CobroController::class, 'fiados'])->name('fiados');
        Route::post('metodos-pago', [CobroController::class, 'crearMetodo'])->name('metodos.store');
        Route::put('metodos-pago/{metodo}', [CobroController::class, 'actualizarMetodo'])->name('metodos.update');
        Route::put('descuentos', [CobroController::class, 'descuentos'])->name('descuentos.update');
        Route::put('balanza', [CobroController::class, 'balanza'])->name('balanza.update');
        Route::put('impresion', [CobroController::class, 'impresion'])->name('impresion.update');
        Route::put('avisos', [CobroController::class, 'avisos'])->name('avisos.update');

        Route::get('apariencia', [MarcaController::class, 'index'])->name('apariencia.index');
        Route::put('apariencia/nombre', [MarcaController::class, 'nombre'])->middleware('throttle:20,1')->name('apariencia.nombre');
        Route::post('apariencia/{tipo}', [MarcaController::class, 'subir'])->whereIn('tipo', Configuracion::IMAGENES_MARCA)->middleware('throttle:20,1')->name('apariencia.subir');
        Route::delete('apariencia/{tipo}', [MarcaController::class, 'quitar'])->whereIn('tipo', Configuracion::IMAGENES_MARCA)->middleware('throttle:20,1')->name('apariencia.quitar');
    });

    // Lo que toca credenciales de la API de facturación: solo con permiso de conexiones.
    Route::prefix('configuracion/empresas/{empresa}/facturacion')->name('facturacion-empresa.')
        ->middleware(['can:'.Permiso::ConexionesGestionar->value, 'throttle:10,1'])
        ->controller(FacturacionEmpresaController::class)->group(function () {
            Route::put('conexion', 'conexion')->name('conexion');
            Route::post('desconectar', 'desconectar')->name('desconectar');
            Route::post('probar', 'probar')->name('probar');
            Route::post('importar', 'importar')->name('importar');
            Route::post('registrar', 'registrar')->name('registrar');
            Route::post('certificado', 'certificado')->name('certificado');
            Route::put('sunat', 'sunat')->name('sunat');
            Route::put('impresos', 'impresos')->name('impresos');
            Route::post('credenciales/regenerar', 'regenerar')->name('regenerar');
            Route::post('credenciales/recuperar', 'solicitarRecuperacion')->name('recuperar');
            Route::post('credenciales/recuperar/verificar', 'verificarRecuperacion')->name('recuperar.verificar');
        });

    Route::prefix('configuracion/conexiones')->name('conexiones.')->middleware('can:'.Permiso::ConexionesGestionar->value)->group(function () {
        Route::get('/', [ConexionController::class, 'index'])->name('index');
        Route::put('documentos', [ConexionController::class, 'documentos'])->name('documentos.update');
        Route::post('documentos/probar', [ConexionController::class, 'probarDocumentos'])->middleware('throttle:10,1')->name('documentos.probar');
    });
});
