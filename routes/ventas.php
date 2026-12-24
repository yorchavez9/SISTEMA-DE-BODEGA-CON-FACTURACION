<?php

use App\Http\Middleware\ConservarAvisos;
use App\Http\Middleware\EvitarDobleEnvio;
use App\Modules\Caja\Http\Controllers\CajaController;
use App\Modules\Facturacion\Http\Controllers\GuiaRemisionController;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Ventas\Http\Controllers\CotizacionController;
use App\Modules\Ventas\Http\Controllers\FiadoController;
use App\Modules\Ventas\Http\Controllers\PosController;
use App\Modules\Ventas\Http\Controllers\VentaController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::prefix('vender')->name('pos.')->middleware('can:'.Permiso::PosUsar->value)->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');

        Route::middleware(ConservarAvisos::class)->group(function () {
            Route::get('productos', [PosController::class, 'productos'])->name('productos');
            Route::get('clientes', [PosController::class, 'clientes'])->name('clientes');
            Route::post('importes', [PosController::class, 'importes'])->name('importes');
            Route::post('espera', [PosController::class, 'guardarEspera'])->name('espera.store');
            Route::post('espera/{espera}/recuperar', [PosController::class, 'recuperarEspera'])->whereNumber('espera')->name('espera.recuperar');
        });

        Route::delete('espera/{espera}', [PosController::class, 'quitarEspera'])->whereNumber('espera')->name('espera.destroy');
    });

    // Presupuestos: quien vende los arma, imprime y convierte en venta.
    Route::prefix('cotizaciones')->name('cotizaciones.')->middleware('can:'.Permiso::PosUsar->value)->group(function () {
        Route::get('/', [CotizacionController::class, 'index'])->name('index');
        Route::post('/', [CotizacionController::class, 'store'])->middleware(ConservarAvisos::class)->name('store');
        Route::get('{cotizacion}/imprimir', [CotizacionController::class, 'imprimir'])->whereNumber('cotizacion')->name('imprimir');
        Route::post('{cotizacion}/cargar', [CotizacionController::class, 'cargar'])->whereNumber('cotizacion')->middleware(ConservarAvisos::class)->name('cargar');
        Route::post('{cotizacion}/anular', [CotizacionController::class, 'anular'])->whereNumber('cotizacion')->name('anular');
    });

    Route::middleware('can:'.Permiso::VentasCobrar->value)->group(function () {
        Route::get('caja', [CajaController::class, 'index'])->name('caja.index');
        Route::get('caja/{sesion}', [CajaController::class, 'show'])->whereNumber('sesion')->name('caja.show');
        Route::post('caja/{sesion}/movimientos', [CajaController::class, 'mover'])->whereNumber('sesion')->middleware(EvitarDobleEnvio::class)->name('caja.mover');
        // Pocos intentos: probar conteos hasta que cuadre revelaría lo esperado.
        Route::post('caja/{sesion}/cerrar', [CajaController::class, 'cerrar'])->whereNumber('sesion')->middleware('throttle:6,10')->name('caja.cerrar');
        Route::post('caja/abrir', [CajaController::class, 'abrir'])->name('caja.abrir');
        Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::post('ventas', [VentaController::class, 'store'])->middleware(ConservarAvisos::class)->name('ventas.store');
        Route::get('ventas/{venta}/ticket', [VentaController::class, 'ticket'])->middleware(ConservarAvisos::class)->name('ventas.ticket');
        Route::get('ventas/{venta}/comprobante', [VentaController::class, 'estado'])->middleware(ConservarAvisos::class)->name('ventas.comprobante');
        Route::get('ventas/{venta}/pdf', [VentaController::class, 'pdf'])->middleware(ConservarAvisos::class)->name('ventas.pdf');
        Route::get('ventas/{venta}/archivos/{tipo}', [VentaController::class, 'archivo'])->whereIn('tipo', ['xml', 'cdr'])->middleware(ConservarAvisos::class)->name('ventas.archivo');
        Route::get('ventas/{venta}/envio', [VentaController::class, 'envio'])->name('ventas.envio');
        Route::post('ventas/{venta}/envio/correo', [VentaController::class, 'enviarCorreo'])->middleware('throttle:10,1')->name('ventas.envio.correo');
        Route::get('ventas/{venta}/guia', [GuiaRemisionController::class, 'verDeVenta'])->name('ventas.guia');
        Route::post('ventas/{venta}/guia', [GuiaRemisionController::class, 'emitirDeVenta'])->middleware('throttle:20,1')->name('ventas.guia.emitir');
        // Las mismas acciones que en un traslado, con el permiso de quien vende.
        Route::put('ventas/guias/{guia}', [GuiaRemisionController::class, 'corregir'])->middleware('throttle:20,1')->name('ventas.guias.corregir');
        Route::post('ventas/guias/{guia}/consultar', [GuiaRemisionController::class, 'consultar'])->middleware('throttle:30,1')->name('ventas.guias.consultar');
        Route::get('ventas/guias/{guia}/pdf', [GuiaRemisionController::class, 'pdf'])->middleware('throttle:30,1')->name('ventas.guias.pdf');
        Route::post('ventas/{venta}/comprobante/consultar', [VentaController::class, 'consultar'])->middleware('throttle:20,1')->name('ventas.consultar');
        Route::get('fiados', [FiadoController::class, 'index'])->name('fiados.index');
        Route::post('fiados/{cliente}/abonos', [FiadoController::class, 'abonar'])->middleware(EvitarDobleEnvio::class)->name('fiados.abonar');
        Route::post('fiados/{cliente}/recordatorios', [FiadoController::class, 'recordar'])->middleware(ConservarAvisos::class)->name('fiados.recordar');
        Route::get('fiados/{cliente}/estado', [FiadoController::class, 'estado'])->middleware(ConservarAvisos::class)->name('fiados.estado');
    });

    Route::middleware('can:'.Permiso::VentasDevolver->value)->group(function () {
        Route::post('ventas/{venta}/devolver', [VentaController::class, 'devolver'])->middleware(EvitarDobleEnvio::class)->name('ventas.devolver');
        Route::post('ventas/{venta}/anular-deuda', [VentaController::class, 'anularDeuda'])->name('ventas.anular-deuda');
        Route::post('abonos/{abono}/anular', [FiadoController::class, 'anular'])->name('abonos.anular');
    });

    Route::prefix('configuracion')->name('configuracion.')->middleware('can:'.Permiso::ConfiguracionGestionar->value)->group(function () {
        Route::post('cajas', [CajaController::class, 'store'])->name('cajas.store');
        Route::put('cajas/{caja}', [CajaController::class, 'update'])->name('cajas.update');
    });
});
