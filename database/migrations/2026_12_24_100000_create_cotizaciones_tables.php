<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un presupuesto: no mueve stock, caja ni comprobantes. Guarda los
        // precios del momento para imprimirlo tal como se ofreció.
        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('estado', 20)->default('vigente')->index();
            $table->date('vence_el');
            $table->string('nota', 255)->nullable();
            $table->decimal('igv_tasa', 5, 2);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2);
            $table->decimal('impuestos', 12, 2);
            $table->decimal('icbper', 12, 2);
            $table->decimal('total', 12, 2);
            $table->foreignId('venta_id')->nullable()->unique()->constrained('ventas')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('cotizacion_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedBigInteger('presentacion_id')->nullable();
            $table->string('descripcion');
            $table->string('presentacion', 100);
            $table->decimal('cantidad', 14, 3);
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('descuento', 12, 2);
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cotizacion_detalles');
        Schema::dropIfExists('cotizaciones');
    }
};
