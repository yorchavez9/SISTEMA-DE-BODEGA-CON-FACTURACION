<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesiones_caja', function (Blueprint $table) {
            $table->decimal('efectivo_esperado', 12, 2)->nullable()->after('cerrada_at');
            $table->decimal('efectivo_contado', 12, 2)->nullable()->after('efectivo_esperado');
            $table->decimal('diferencia', 12, 2)->nullable()->after('efectivo_contado');
            $table->json('arqueo')->nullable()->after('diferencia');
            $table->string('motivo_diferencia')->nullable()->after('arqueo');
            $table->foreignId('user_cierra_id')->nullable()->after('motivo_diferencia')->constrained('users')->restrictOnDelete();
        });

        Schema::table('pagos_proveedor', function (Blueprint $table) {
            // Nulo si el dinero no salió de una caja.
            $table->foreignId('sesion_caja_id')->nullable()->after('metodo_pago_id')->constrained('sesiones_caja')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pagos_proveedor', fn (Blueprint $table) => $table->dropConstrainedForeignId('sesion_caja_id'));
        Schema::table('sesiones_caja', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_cierra_id');
            $table->dropColumn(['efectivo_esperado', 'efectivo_contado', 'diferencia', 'arqueo', 'motivo_diferencia']);
        });
    }
};
