<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conteos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            // Nula: todo el inventario de la sucursal.
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->string('estado', 10);
            $table->string('nota')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_cierra_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cerrado_at')->nullable();
            $table->timestamps();
            $table->index(['sucursal_id', 'estado']);
        });

        Schema::create('conteo_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conteo_id')->constrained('conteos')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->decimal('contada', 14, 3);
            // El stock del sistema cuando se contó: lo vendido después no es faltante.
            $table->decimal('esperada', 14, 3);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['conteo_id', 'producto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conteo_detalles');
        Schema::dropIfExists('conteos');
    }
};
