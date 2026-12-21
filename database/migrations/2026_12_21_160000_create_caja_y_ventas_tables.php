<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->string('nombre', 50);
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['sucursal_id', 'nombre']);
        });

        Schema::create('sesiones_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('monto_apertura', 12, 2);
            $table->timestamp('abierta_at');
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();
            // Vale solo mientras está abierta: impide dos sesiones a la vez en la misma caja.
            $table->unsignedBigInteger('caja_abierta_id')->nullable()->storedAs('if(cerrada_at is null, caja_id, null)')->unique();
        });

        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('tipo', 20);
            $table->decimal('monto', 12, 2);
            $table->string('origen_tipo', 40)->nullable();
            $table->unsignedBigInteger('origen_id')->nullable();
            $table->string('concepto');
            $table->timestamp('created_at');
            $table->index(['origen_tipo', 'origen_id']);
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('tipo_documento', 2);
            $table->string('modo_envio', 10)->nullable();
            $table->decimal('igv_tasa', 5, 2);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2);
            $table->decimal('impuestos', 12, 2);
            $table->decimal('icbper', 12, 2);
            $table->decimal('total', 12, 2);
            $table->decimal('redondeo', 12, 2);
            $table->decimal('saldo', 12, 2);
            $table->decimal('devuelto', 12, 2)->default(0);
            $table->date('vence_el')->nullable();
            $table->timestamps();
            $table->index(['sucursal_id', 'created_at']);
            $table->index(['cliente_id', 'saldo']);
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('descripcion');
            $table->string('presentacion', 100);
            $table->string('unidad_sunat', 5);
            $table->decimal('cantidad', 14, 3);
            $table->decimal('devuelta', 14, 3)->default(0);
            $table->decimal('factor', 14, 3);
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('descuento', 12, 2);
            $table->char('tip_afe_igv', 2);
            $table->decimal('base', 12, 2);
            $table->decimal('impuesto', 12, 2);
            $table->decimal('icbper', 12, 2);
            $table->decimal('total', 12, 2);
            $table->decimal('costo_unitario', 14, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('venta_pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->decimal('monto', 12, 2);
            $table->decimal('recibido', 12, 2);
            $table->decimal('vuelto', 12, 2);
            $table->string('referencia', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('abonos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('monto', 12, 2);
            $table->string('referencia', 50)->nullable();
            $table->timestamp('anulado_at')->nullable();
            $table->foreignId('user_anula_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('devoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->nullable()->constrained('metodos_pago')->restrictOnDelete();
            $table->string('motivo');
            $table->decimal('total', 12, 2);
            $table->decimal('reembolso', 12, 2);
            $table->timestamps();
        });

        Schema::create('devolucion_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devolucion_id')->constrained('devoluciones')->restrictOnDelete();
            $table->foreignId('venta_detalle_id')->constrained('venta_detalles')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('importe', 12, 2);
            $table->boolean('reingresa_stock');
            $table->timestamps();
        });

        Schema::create('ventas_en_espera', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('nota', 100)->nullable();
            $table->json('lineas');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE ventas ADD CONSTRAINT ventas_saldo_valido CHECK (saldo >= 0 AND saldo <= total AND devuelto <= total)');
        DB::statement('ALTER TABLE venta_detalles ADD CONSTRAINT venta_detalles_devuelta_valida CHECK (devuelta >= 0 AND devuelta <= cantidad)');

        $fechas = ['created_at' => now(), 'updated_at' => now()];

        foreach (DB::table('sucursales')->pluck('id') as $sucursal) {
            DB::table('cajas')->insert(['sucursal_id' => $sucursal, 'nombre' => 'Caja 1', ...$fechas]);
        }
    }

    public function down(): void
    {
        foreach (['ventas_en_espera', 'devolucion_detalles', 'devoluciones', 'abonos', 'venta_pagos', 'venta_detalles', 'ventas', 'movimientos_caja', 'sesiones_caja', 'cajas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
