<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** La guía de remisión también acompaña el reparto de una venta al cliente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guias_remision', function (Blueprint $table) {
            $table->foreignId('transferencia_id')->nullable()->change();
            $table->foreignId('venta_id')->nullable()->after('transferencia_id')->constrained('ventas')->restrictOnDelete();
            $table->index(['venta_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::table('guias_remision', function (Blueprint $table) {
            $table->dropIndex(['venta_id', 'estado']);
            $table->dropConstrainedForeignId('venta_id');
        });
    }
};
