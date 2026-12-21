<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('marcas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->timestamps();
        });

        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_sunat', 3)->unique();
            $table->string('nombre', 50);
            $table->boolean('permite_decimales')->default(false);
            $table->timestamps();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_interno', 30)->nullable()->unique();
            $table->string('nombre', 200)->index();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->foreignId('marca_id')->nullable()->constrained('marcas')->restrictOnDelete();
            $table->foreignId('unidad_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->char('tip_afe_igv', 2);
            $table->boolean('afecto_icbper')->default(false);
            $table->decimal('precio_venta', 12, 2);
            $table->boolean('es_servicio')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('producto_presentaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->foreignId('unidad_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('factor', 14, 3);
            $table->decimal('precio_venta', 12, 2);
            $table->timestamps();
        });

        Schema::create('producto_codigos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('producto_presentaciones')->cascadeOnDelete();
            $table->string('codigo', 50)->unique();
            $table->timestamps();
        });

        Schema::create('existencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3)->default(0);
            $table->decimal('costo_promedio', 14, 6)->default(0);
            $table->decimal('stock_minimo', 14, 3)->default(0);
            $table->decimal('stock_maximo', 14, 3)->nullable();
            $table->timestamps();
            $table->unique(['producto_id', 'sucursal_id']);
        });

        Schema::create('movimientos_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('tipo', 30);
            $table->decimal('cantidad', 14, 3);
            $table->decimal('costo_unitario', 14, 6);
            $table->decimal('saldo_cantidad', 14, 3);
            $table->decimal('saldo_costo', 14, 6);
            $table->string('origen_tipo', 50)->nullable();
            $table->unsignedBigInteger('origen_id')->nullable();
            $table->string('motivo')->nullable();
            $table->timestamp('created_at');
            $table->index(['producto_id', 'sucursal_id', 'id']);
            $table->index(['origen_tipo', 'origen_id']);
        });

        Schema::create('transferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_origen_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('sucursal_destino_id')->constrained('sucursales')->restrictOnDelete();
            $table->string('estado', 10);
            $table->string('nota')->nullable();
            $table->foreignId('user_envia_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_cierra_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transferencia_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transferencia_id')->constrained('transferencias')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->decimal('cantidad_enviada', 14, 3);
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->decimal('costo_unitario', 14, 6);
            $table->string('motivo_diferencia')->nullable();
            $table->timestamps();
            $table->unique(['transferencia_id', 'producto_id']);
        });

        // Última barrera: ni un error de programación puede dejar stock negativo.
        DB::statement('ALTER TABLE existencias ADD CONSTRAINT existencias_no_negativas CHECK (cantidad >= 0)');
        DB::statement('ALTER TABLE producto_presentaciones ADD CONSTRAINT presentaciones_factor_positivo CHECK (factor > 0)');

        // Códigos del catálogo 03 de SUNAT de uso habitual en una bodega.
        foreach ([
            ['NIU', 'Unidad', false],
            ['KGM', 'Kilogramo', true],
            ['GRM', 'Gramo', true],
            ['LTR', 'Litro', true],
            ['MTR', 'Metro', true],
            ['BX', 'Caja', false],
            ['PK', 'Paquete', false],
            ['BG', 'Bolsa', false],
            ['BO', 'Botella', false],
            ['CA', 'Lata', false],
            ['DZN', 'Docena', false],
            ['ZZ', 'Servicio', false],
        ] as [$codigo, $nombre, $decimales]) {
            DB::table('unidades_medida')->insert([
                'codigo_sunat' => $codigo, 'nombre' => $nombre, 'permite_decimales' => $decimales,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach ([
            'transferencia_detalles', 'transferencias', 'movimientos_stock', 'existencias', 'producto_codigos',
            'producto_presentaciones', 'productos', 'unidades_medida', 'marcas', 'categorias',
        ] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
