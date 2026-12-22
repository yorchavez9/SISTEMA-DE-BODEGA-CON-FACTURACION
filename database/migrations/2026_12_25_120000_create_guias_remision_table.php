<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guía de remisión remitente (09) de un traslado entre sucursales,
        // emitida por medio de la API. «aceptada» solo con respuesta de SUNAT.
        Schema::create('guias_remision', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('transferencia_id')->constrained('transferencias')->restrictOnDelete();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('entorno', 10);
            $table->char('serie', 4);
            $table->unsignedInteger('correlativo');
            $table->date('fecha_traslado');
            $table->longText('payload');
            $table->uuid('clave')->unique();
            $table->unsignedBigInteger('api_id')->nullable();
            $table->string('estado', 20);
            $table->string('codigo_sunat', 30)->nullable();
            $table->text('mensaje')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('proximo_intento_at')->nullable()->index();
            $table->timestamp('aceptada_at')->nullable();
            $table->timestamps();
            $table->unique(['entorno', 'serie', 'correlativo']);
            $table->index(['transferencia_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guias_remision');
    }
};
