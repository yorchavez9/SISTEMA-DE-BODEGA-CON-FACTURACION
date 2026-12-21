<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->boolean('controla_vencimiento')->default(false)->after('es_servicio');
        });

        // Parte del stock con fecha de vencimiento. Lo que no está en un lote es stock "sin fecha".
        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos');
            $table->foreignId('sucursal_id')->constrained('sucursales');
            $table->date('vence_el');
            $table->string('codigo', 30)->nullable();
            $table->decimal('inicial', 14, 3);
            $table->decimal('cantidad', 14, 3);
            // El movimiento que lo hizo entrar: su origen (compra, transferencia…) es el del lote.
            $table->foreignId('movimiento_stock_id')->constrained('movimientos_stock');
            $table->timestamps();
            $table->index(['producto_id', 'sucursal_id', 'vence_el']);
            $table->index(['sucursal_id', 'vence_el']);
        });

        // Qué lotes creó o consumió cada movimiento: así una devolución recupera sus fechas.
        Schema::table('movimientos_stock', function (Blueprint $table) {
            $table->json('lotes')->nullable()->after('motivo');
        });

        Schema::table('compra_detalles', function (Blueprint $table) {
            $table->date('vence_el')->nullable()->after('costo_unitario');
            $table->string('lote', 30)->nullable()->after('vence_el');
        });
    }

    public function down(): void
    {
        Schema::table('compra_detalles', fn (Blueprint $table) => $table->dropColumn(['vence_el', 'lote']));
        Schema::table('movimientos_stock', fn (Blueprint $table) => $table->dropColumn('lotes'));
        Schema::dropIfExists('lotes');
        Schema::table('productos', fn (Blueprint $table) => $table->dropColumn('controla_vencimiento'));
    }
};
