<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que un cliente ya debía al empezar a usar el sistema. Se cobra como
 * cualquier fiado, pero no nace en una caja ni cuenta como venta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->boolean('es_deuda_anterior')->default(false)->after('uuid');
            $table->unsignedBigInteger('sesion_caja_id')->nullable()->change();
        });

        DB::statement('ALTER TABLE ventas ADD CONSTRAINT ventas_con_caja CHECK (es_deuda_anterior OR sesion_caja_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ventas DROP CONSTRAINT ventas_con_caja');

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn('es_deuda_anterior');
            $table->unsignedBigInteger('sesion_caja_id')->nullable(false)->change();
        });
    }
};
