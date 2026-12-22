<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lo último que respondió SUNAT, por medio de la API, sobre el
        // comprobante del proveedor (Consulta Integrada CPE).
        Schema::table('compras', function (Blueprint $table) {
            $table->json('sunat')->nullable()->after('motivo_anulacion');
            $table->timestamp('sunat_consultada_at')->nullable()->after('sunat');
        });
    }

    public function down(): void
    {
        Schema::table('compras', function (Blueprint $table) {
            $table->dropColumn(['sunat', 'sunat_consultada_at']);
        });
    }
};
