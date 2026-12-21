<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresa', function (Blueprint $table) {
            $table->id();
            $table->char('ruc', 11)->nullable();
            $table->string('razon_social')->nullable();
            $table->string('nombre_comercial')->nullable();
            $table->string('direccion')->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->string('departamento', 60)->nullable();
            $table->string('provincia', 60)->nullable();
            $table->string('distrito', 60)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('regimen', 10)->nullable();
            $table->unsignedTinyInteger('nrus_categoria')->nullable();
            $table->decimal('igv_tasa', 5, 2)->default(18);
            $table->timestamp('sincronizada_at')->nullable();
            $table->string('modo_envio_boletas', 10)->default('individual');
            $table->char('hora_resumen', 5)->default('23:00');
            $table->timestamps();
        });

        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->char('cod_local', 4)->unique();
            $table->string('direccion')->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('sucursal_user', function (Blueprint $table) {
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'sucursal_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Última sucursal usada: con ella empieza la siguiente sesión.
            $table->foreignId('sucursal_id')->nullable()->after('activo')->constrained('sucursales')->nullOnDelete();
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->char('tipo_comprobante', 2);
            $table->char('serie', 4);
            $table->unsignedInteger('ultimo_correlativo')->default(0);
            $table->string('entorno', 10);
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['entorno', 'tipo_comprobante', 'serie']);
        });

        Schema::create('metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 50)->unique();
            $table->string('tipo', 20);
            $table->boolean('requiere_referencia')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 50)->unique();
            $table->json('valor');
            $table->timestamps();
        });

        Schema::create('conexiones_facturacion', function (Blueprint $table) {
            $table->id();
            $table->string('base_url');
            $table->text('api_key');
            $table->text('api_secret');
            $table->string('entorno', 10);
            $table->timestamp('verificada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('conexion_documentos', function (Blueprint $table) {
            $table->id();
            $table->text('token');
            $table->timestamp('verificada_at')->nullable();
            $table->timestamps();
        });

        $this->datosIniciales();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('sucursal_id'));

        foreach (['conexion_documentos', 'conexiones_facturacion', 'configuraciones', 'metodos_pago', 'series', 'sucursal_user', 'sucursales', 'empresa'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    /** El sistema siempre tiene una empresa, una sucursal principal y con qué cobrar. */
    private function datosIniciales(): void
    {
        $fechas = ['created_at' => now(), 'updated_at' => now()];

        DB::table('empresa')->insert($fechas);

        $principal = DB::table('sucursales')->insertGetId(['nombre' => 'Principal', 'cod_local' => '0000', ...$fechas]);
        DB::table('sucursal_user')->insertUsing(
            ['user_id', 'sucursal_id'],
            DB::table('users')->select('id')->selectRaw('?', [$principal]),
        );

        foreach ([
            ['Efectivo', 'efectivo', false],
            ['Yape', 'billetera', true],
            ['Plin', 'billetera', true],
            ['Tarjeta', 'tarjeta', true],
            ['Transferencia', 'transferencia', true],
        ] as [$nombre, $tipo, $referencia]) {
            DB::table('metodos_pago')->insert(['nombre' => $nombre, 'tipo' => $tipo, 'requiere_referencia' => $referencia, ...$fechas]);
        }
    }
};
