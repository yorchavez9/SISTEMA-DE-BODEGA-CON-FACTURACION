<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precio distinto en una sucursal: de la unidad base (sin presentación)
        // o de una presentación. Si no hay fila, rige el precio del catálogo.
        Schema::create('precios_sucursal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('producto_presentaciones')->cascadeOnDelete();
            $table->decimal('precio', 12, 2);
            // La presentación o 0 para la unidad base: en un índice único de MySQL
            // NULL no choca con NULL. No es columna calculada porque MySQL no la
            // admite junto al borrado en cascada. La llena el modelo.
            $table->unsignedBigInteger('presentacion_clave')->default(0);
            $table->timestamps();

            $table->unique(['producto_id', 'sucursal_id', 'presentacion_clave'], 'precios_sucursal_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precios_sucursal');
    }
};
