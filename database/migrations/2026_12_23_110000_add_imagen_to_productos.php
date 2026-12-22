<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $tabla) {
            // Ruta en el disco local; la foto ya reducida a WEBP.
            $tabla->string('imagen_path')->nullable()->after('nombre');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $tabla) {
            $tabla->dropColumn('imagen_path');
        });
    }
};
