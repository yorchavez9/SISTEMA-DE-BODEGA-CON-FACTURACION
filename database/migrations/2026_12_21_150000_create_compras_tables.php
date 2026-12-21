<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('tipo_comprobante', 2);
            $table->string('serie', 20)->nullable();
            $table->string('numero', 20)->nullable();
            $table->date('fecha');
            $table->string('condicion', 10);
            $table->date('vence_el')->nullable();
            $table->decimal('igv_tasa', 5, 2);
            $table->boolean('importes_con_igv');
            $table->boolean('credito_fiscal');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('impuestos', 12, 2);
            $table->decimal('total', 12, 2);
            $table->decimal('saldo', 12, 2);
            // Nulo al anular: así el mismo documento se puede volver a registrar.
            $table->boolean('vigente')->nullable()->default(true);
            $table->timestamp('anulada_at')->nullable();
            $table->foreignId('user_anula_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->unique(['proveedor_id', 'tipo_comprobante', 'serie', 'numero', 'vigente'], 'compras_documento_unique');
            $table->index(['sucursal_id', 'fecha']);
        });

        Schema::create('compra_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compra_id')->constrained('compras')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('presentacion', 100);
            $table->decimal('cantidad', 14, 3);
            $table->decimal('factor', 14, 3);
            $table->decimal('importe', 12, 2);
            $table->decimal('costo_unitario', 14, 6);
            $table->timestamps();
        });

        Schema::create('pagos_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compra_id')->constrained('compras')->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('monto', 12, 2);
            $table->string('referencia', 50)->nullable();
            $table->timestamp('anulado_at')->nullable();
            $table->foreignId('user_anula_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE compras ADD CONSTRAINT compras_saldo_valido CHECK (saldo >= 0 AND saldo <= total)');
        DB::statement('ALTER TABLE pagos_proveedor ADD CONSTRAINT pagos_proveedor_monto_positivo CHECK (monto > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_proveedor');
        Schema::dropIfExists('compra_detalles');
        Schema::dropIfExists('compras');
    }
};
