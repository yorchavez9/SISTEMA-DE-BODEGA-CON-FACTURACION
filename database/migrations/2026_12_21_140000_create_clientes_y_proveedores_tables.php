<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->char('tipo_doc', 1)->nullable();
            $table->string('num_doc', 15)->nullable()->index();
            $table->string('nombre', 200)->index();
            $table->string('direccion')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->decimal('limite_credito', 12, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['tipo_doc', 'num_doc']);
        });

        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->char('tipo_doc', 1)->nullable();
            $table->string('num_doc', 15)->nullable()->index();
            $table->string('nombre', 200)->index();
            $table->string('contacto', 100)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['tipo_doc', 'num_doc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('clientes');
    }
};
