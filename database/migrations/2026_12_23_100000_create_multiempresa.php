<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Varias empresas (RUC) en un solo sistema. Cada sucursal emite con el RUC de
 * su empresa, y cada empresa tiene su propia cuenta en la API de facturación.
 * Catálogo, clientes, proveedores y usuarios siguen siendo comunes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('empresa', 'empresas');

        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('activa')->default(true)->after('id');
            $table->unique('ruc');
        });

        $empresa = (int) DB::table('empresas')->orderBy('id')->value('id');

        Schema::table('sucursales', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->restrictOnDelete();
        });
        DB::table('sucursales')->update(['empresa_id' => $empresa]);

        Schema::table('sucursales', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable(false)->change();
            // El código de establecimiento es de SUNAT: se repite entre RUC distintos.
            $table->dropUnique(['cod_local']);
            $table->unique(['empresa_id', 'cod_local']);
        });

        Schema::table('conexiones_facturacion', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->cascadeOnDelete();
        });
        DB::table('conexiones_facturacion')->update(['empresa_id' => $empresa]);

        Schema::table('conexiones_facturacion', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable(false)->unique()->change();
        });

        // La empresa se copia en la serie y el comprobante: así la numeración
        // es única por RUC, que es como la controla SUNAT.
        Schema::table('series', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->restrictOnDelete();
        });
        DB::table('series')->update(['empresa_id' => $empresa]);

        Schema::table('series', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable(false)->change();
            $table->dropUnique(['entorno', 'tipo_comprobante', 'serie']);
            $table->unique(['empresa_id', 'entorno', 'tipo_comprobante', 'serie'], 'series_empresa_numero_unique');
        });

        Schema::table('comprobantes', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->restrictOnDelete();
        });
        DB::table('comprobantes')->update(['empresa_id' => $empresa]);

        Schema::table('comprobantes', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable(false)->change();
            $table->dropUnique(['entorno', 'tipo', 'serie', 'correlativo']);
            $table->unique(['empresa_id', 'entorno', 'tipo', 'serie', 'correlativo'], 'comprobantes_empresa_numero_unique');
            $table->dropIndex(['entorno', 'modo_envio', 'fecha_emision', 'estado']);
            $table->index(['empresa_id', 'entorno', 'modo_envio', 'fecha_emision', 'estado'], 'comprobantes_empresa_envio_index');
            $table->dropIndex(['entorno', 'tipo', 'api_id']);
            $table->index(['empresa_id', 'entorno', 'tipo', 'api_id'], 'comprobantes_empresa_api_index');
        });

        Schema::table('resumenes_diarios', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->restrictOnDelete();
        });
        DB::table('resumenes_diarios')->update(['empresa_id' => $empresa]);

        Schema::table('resumenes_diarios', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable(false)->change();
            $table->dropIndex(['entorno', 'fecha_resumen', 'estado']);
            $table->index(['empresa_id', 'entorno', 'fecha_resumen', 'estado'], 'resumenes_empresa_fecha_index');
        });
    }

    public function down(): void
    {
        Schema::table('resumenes_diarios', function (Blueprint $table) {
            $table->dropIndex('resumenes_empresa_fecha_index');
            $table->index(['entorno', 'fecha_resumen', 'estado']);
            $table->dropConstrainedForeignId('empresa_id');
        });

        Schema::table('comprobantes', function (Blueprint $table) {
            $table->dropUnique('comprobantes_empresa_numero_unique');
            $table->unique(['entorno', 'tipo', 'serie', 'correlativo']);
            $table->dropIndex('comprobantes_empresa_envio_index');
            $table->index(['entorno', 'modo_envio', 'fecha_emision', 'estado']);
            $table->dropIndex('comprobantes_empresa_api_index');
            $table->index(['entorno', 'tipo', 'api_id']);
            $table->dropConstrainedForeignId('empresa_id');
        });

        Schema::table('series', function (Blueprint $table) {
            $table->dropUnique('series_empresa_numero_unique');
            $table->unique(['entorno', 'tipo_comprobante', 'serie']);
            $table->dropConstrainedForeignId('empresa_id');
        });

        Schema::table('conexiones_facturacion', function (Blueprint $table) {
            $table->dropUnique(['empresa_id']);
            $table->dropConstrainedForeignId('empresa_id');
        });

        Schema::table('sucursales', function (Blueprint $table) {
            $table->dropUnique(['empresa_id', 'cod_local']);
            $table->unique('cod_local');
            $table->dropConstrainedForeignId('empresa_id');
        });

        Schema::table('empresas', function (Blueprint $table) {
            $table->dropUnique(['ruc']);
            $table->dropColumn('activa');
        });

        Schema::rename('empresas', 'empresa');
    }
};
