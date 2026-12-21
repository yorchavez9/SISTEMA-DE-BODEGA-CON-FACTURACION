<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('precios_cantidad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            // Desde esta cantidad de la línea, cada unidad cuesta `precio`.
            $table->decimal('desde', 14, 3);
            $table->decimal('precio', 12, 2);
            $table->timestamps();
            $table->unique(['producto_id', 'desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precios_cantidad');
    }
};
