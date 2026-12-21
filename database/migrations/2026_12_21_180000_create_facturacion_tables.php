<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conexiones_facturacion', function (Blueprint $table) {
            $table->timestamp('pausada_at')->nullable();
            $table->string('pausa_motivo')->nullable();
        });

        Schema::table('series', function (Blueprint $table) {
            $table->timestamp('sincronizada_at')->nullable();
        });

        Schema::table('devoluciones', function (Blueprint $table) {
            $table->string('tramite', 20)->nullable()->index();
            $table->string('tramite_mensaje', 500)->nullable();
        });

        Schema::create('resumenes_diarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('entorno', 10);
            $table->date('fecha_resumen');
            $this->tramite($table);
            $table->index(['entorno', 'fecha_resumen', 'estado']);
        });

        Schema::create('comprobantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('devolucion_id')->nullable()->unique()->constrained('devoluciones')->restrictOnDelete();
            $table->foreignId('comprobante_afectado_id')->nullable()->constrained('comprobantes')->restrictOnDelete();
            $table->foreignId('resumen_id')->nullable()->constrained('resumenes_diarios')->restrictOnDelete();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->char('tipo', 2);
            $table->string('modo_envio', 20)->nullable();
            $table->string('entorno', 10);
            $table->char('serie', 4);
            $table->unsignedInteger('correlativo');
            $table->date('fecha_emision');
            $table->decimal('total', 12, 2);
            $table->decimal('total_api', 12, 2)->nullable();
            // Texto y no JSON: MySQL reordenaría las claves y la API exige repetir el mismo cuerpo.
            $table->longText('payload');
            $table->uuid('clave')->unique();
            $table->unsignedBigInteger('api_id')->nullable();
            $table->string('estado', 20);
            $table->string('codigo_sunat', 30)->nullable();
            $table->text('mensaje')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('proximo_intento_at')->nullable()->index();
            $table->timestamp('aceptado_at')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->timestamps();
            $table->unique(['entorno', 'tipo', 'serie', 'correlativo']);
            $table->index(['sucursal_id', 'estado']);
            $table->index(['entorno', 'modo_envio', 'fecha_emision', 'estado']);
            $table->index(['entorno', 'tipo', 'api_id']);
        });

        Schema::create('comprobante_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('estado', 20);
            $table->text('mensaje')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('anulaciones_electronicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete();
            $table->foreignId('devolucion_id')->unique()->constrained('devoluciones')->restrictOnDelete();
            $table->string('motivo');
            $this->tramite($table);
        });

        Schema::create('api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_id')->nullable()->constrained('comprobantes')->restrictOnDelete();
            $table->string('metodo', 10);
            $table->string('ruta', 500);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duracion_ms');
            $table->longText('solicitud')->nullable();
            $table->longText('respuesta')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_logs');
        Schema::dropIfExists('anulaciones_electronicas');
        Schema::dropIfExists('comprobante_eventos');
        Schema::dropIfExists('comprobantes');
        Schema::dropIfExists('resumenes_diarios');
        Schema::table('devoluciones', fn (Blueprint $table) => $table->dropColumn(['tramite', 'tramite_mensaje']));
        Schema::table('series', fn (Blueprint $table) => $table->dropColumn('sincronizada_at'));
        Schema::table('conexiones_facturacion', fn (Blueprint $table) => $table->dropColumn(['pausada_at', 'pausa_motivo']));
    }

    /** Lo común a un resumen y a una anulación: se envían y se consultan igual. */
    private function tramite(Blueprint $table): void
    {
        $table->uuid('clave')->unique();
        $table->unsignedBigInteger('api_id')->nullable();
        $table->string('identificador', 50)->nullable();
        $table->string('estado', 20);
        $table->text('mensaje')->nullable();
        $table->unsignedInteger('intentos')->default(0);
        $table->timestamp('proximo_intento_at')->nullable()->index();
        $table->timestamps();
    }
};
