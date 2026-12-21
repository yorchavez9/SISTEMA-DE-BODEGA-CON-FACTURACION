<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los reportes filtran por fecha. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devoluciones', fn (Blueprint $table) => $table->index('created_at'));
        Schema::table('movimientos_caja', fn (Blueprint $table) => $table->index('created_at'));
        Schema::table('sesiones_caja', fn (Blueprint $table) => $table->index('abierta_at'));
        Schema::table('movimientos_stock', fn (Blueprint $table) => $table->index(['sucursal_id', 'created_at']));
        Schema::table('comprobantes', fn (Blueprint $table) => $table->index(['sucursal_id', 'fecha_emision']));
    }

    public function down(): void
    {
        // Cada llave foránea necesita un índice propio antes de quitar el compuesto.
        Schema::table('comprobantes', fn (Blueprint $table) => $table->dropIndex(['sucursal_id', 'fecha_emision']));
        Schema::table('movimientos_stock', function (Blueprint $table) {
            $table->index('sucursal_id', 'movimientos_stock_sucursal_id_foreign');
            $table->dropIndex(['sucursal_id', 'created_at']);
        });
        Schema::table('sesiones_caja', fn (Blueprint $table) => $table->dropIndex(['abierta_at']));
        Schema::table('movimientos_caja', fn (Blueprint $table) => $table->dropIndex(['created_at']));
        Schema::table('devoluciones', fn (Blueprint $table) => $table->dropIndex(['created_at']));
    }
};
