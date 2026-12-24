<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Detracciones (SPOT): el bien sujeto y su porcentaje en cada producto, la
 * cuenta del Banco de la Nación de la empresa y lo calculado en cada venta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('detraccion_codigo', 3)->nullable()->after('afecto_icbper');
            $table->decimal('detraccion_porcentaje', 5, 2)->nullable()->after('detraccion_codigo');
        });

        Schema::table('empresas', function (Blueprint $table) {
            $table->string('cuenta_detracciones', 20)->nullable()->after('hora_resumen');
        });

        Schema::table('ventas', function (Blueprint $table) {
            // Lo que se envió en la factura: código, porcentaje, monto y cuenta.
            $table->json('detraccion')->nullable()->after('vence_el');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', fn (Blueprint $table) => $table->dropColumn('detraccion'));
        Schema::table('empresas', fn (Blueprint $table) => $table->dropColumn('cuenta_detracciones'));
        Schema::table('productos', fn (Blueprint $table) => $table->dropColumn(['detraccion_codigo', 'detraccion_porcentaje']));
    }
};
