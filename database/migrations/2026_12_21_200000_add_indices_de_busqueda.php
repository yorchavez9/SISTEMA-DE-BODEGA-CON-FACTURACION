<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Medidos con 110 000 ventas: fiados pendientes y búsqueda por número. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', fn (Blueprint $table) => $table->index(['sucursal_id', 'saldo']));
        Schema::table('comprobantes', fn (Blueprint $table) => $table->index(['serie', 'correlativo']));
    }

    public function down(): void
    {
        Schema::table('comprobantes', fn (Blueprint $table) => $table->dropIndex(['serie', 'correlativo']));
        Schema::table('ventas', fn (Blueprint $table) => $table->dropIndex(['sucursal_id', 'saldo']));
    }
};
