<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que la API informa además del estado: observaciones de SUNAT y archivos que ya tiene. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->json('observaciones')->nullable()->after('mensaje');
            $table->json('archivos')->nullable()->after('observaciones');
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->dropColumn(['observaciones', 'archivos']);
        });
    }
};
