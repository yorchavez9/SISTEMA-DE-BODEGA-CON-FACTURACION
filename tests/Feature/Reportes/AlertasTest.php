<?php

namespace Tests\Feature\Reportes;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Support\Cantidad;
use App\Support\Dinero;
use App\Support\EstadoCola;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class AlertasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        // El trabajador de la cola está vivo, salvo en la prueba que lo detiene.
        app(EstadoCola::class)->registrarLatido();
    }

    public function test_avisa_como_urgente_que_los_procesos_en_segundo_plano_se_detuvieron(): void
    {
        $this->conexion(verificada: true);
        $this->travel(2)->hours();

        $this->actingAs($this->admin)->getJson('/alertas')
            ->assertJsonPath('alertas.0.clave', 'procesos')
            ->assertJsonPath('alertas.0.nivel', 'critica')
            ->assertJsonPath('alertas.0.detalle', 'No se envían comprobantes a SUNAT. Última actividad: hace 2 horas.');

        // Quien no ve el estado del sistema no recibe esa alerta.
        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->getJson('/alertas')->assertJsonMissing(['clave' => 'procesos']);
    }

    public function test_sin_nada_pendiente_no_hay_alertas_salvo_la_conexion(): void
    {
        $this->actingAs($this->admin)->getJson('/alertas')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'alertas')
            ->assertJsonPath('alertas.0.clave', 'facturacion')
            ->assertJsonPath('alertas.0.titulo', 'Facturación electrónica sin conectar');

        $this->conexion(verificada: true);
        $this->getJson('/alertas')->assertJsonCount(0, 'alertas');
    }

    public function test_reune_lo_que_necesita_atencion_con_lo_critico_primero(): void
    {
        $this->conexion(verificada: false);
        $movimientos = app(RegistrarMovimiento::class);
        $principal = $this->principal();

        $leche = $this->producto('Leche', datos: ['controla_vencimiento' => true]);
        $movimientos->entrada($this->admin, $principal, $leche, Cantidad::de(5), '3', 'Inicial', today()->subDay()->toDateString());
        $movimientos->entrada($this->admin, $principal, $leche, Cantidad::de(5), '3', 'Inicial', today()->addDays(3)->toDateString());

        $azucar = $this->producto('Azúcar');
        $movimientos->entrada($this->admin, $principal, $azucar, Cantidad::de(2), '3', 'Inicial');
        Existencia::query()->where('producto_id', $azucar->id)->update(['stock_minimo' => 5]);

        $arroz = $this->producto('Arroz');
        $movimientos->entrada($this->admin, $principal, $arroz, Cantidad::de(1), '3', 'Inicial');
        $movimientos->salida($this->admin, $principal, $arroz, Cantidad::de(1), 'Merma');

        $cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45781236', 'nombre' => 'María', 'limite_credito' => 100]);
        DB::table('ventas')->insert([
            'uuid' => 'a', 'es_deuda_anterior' => true, 'sucursal_id' => $principal->id, 'cliente_id' => $cliente->id, 'user_id' => $this->admin->id, 'tipo_documento' => '00', 'igv_tasa' => 18,
            'subtotal' => 10, 'descuento' => 0, 'impuestos' => 0, 'icbper' => 0, 'total' => 10, 'redondeo' => 0, 'saldo' => 10,
            'vence_el' => today()->subDays(2)->toDateString(), 'created_at' => now()->subDays(32), 'updated_at' => now(),
        ]);

        $this->travelTo(now()->subDay());
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(50));
        $this->travelBack();
        $this->travelTo('2026-12-21 10:00:00');

        $alertas = $this->actingAs($this->admin)->getJson('/alertas')->assertOk()->json('alertas');

        $this->assertSame(
            ['vencidos', 'facturacion', 'por_vencer', 'agotados', 'stock_bajo', 'fiados', 'cajas'],
            array_column($alertas, 'clave'),
        );
        $porClave = array_column($alertas, null, 'clave');
        $this->assertSame(['critica', '1 lote vencido', '/vencimientos?ver=vencidos'], [$porClave['vencidos']['nivel'], $porClave['vencidos']['titulo'], $porClave['vencidos']['href']]);
        $this->assertSame('Conexión con la API sin verificar', $porClave['facturacion']['titulo']);
        $this->assertSame('/inventario?stock=agotado', $porClave['agotados']['href']);
        $this->assertSame(['1 producto con stock bajo', '/inventario?stock=bajo'], [$porClave['stock_bajo']['titulo'], $porClave['stock_bajo']['href']]);
        $this->assertSame(['1 cliente con fiado vencido', 'Deben S/ 10.00 ya vencidos.'], [$porClave['fiados']['titulo'], $porClave['fiados']['detalle']]);
        $this->assertSame('/caja', $porClave['cajas']['href']);

        // El cajero ve lo que su rol le deja abrir: ni la configuración ni la caja que abrió otro.
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->assertSame(['vencidos', 'por_vencer', 'agotados', 'stock_bajo', 'fiados'], array_column($this->actingAs($cajero)->getJson('/alertas')->json('alertas'), 'clave'));
    }

    public function test_consultarla_no_consume_los_avisos_de_la_pagina(): void
    {
        // Una acción guarda su aviso para la página siguiente; la campana consulta antes de que llegue.
        $this->actingAs($this->admin)->put('/configuracion/apariencia/nombre', ['nombre' => 'Mi bodega'])->assertRedirect();
        $this->getJson('/alertas')->assertOk();
        $this->getJson('/alertas')->assertOk();

        $this->get('/dashboard')->assertSee('"message":"Nombre del sistema guardado."', false);
        auth()->logout();
        $this->getJson('/alertas')->assertUnauthorized();
    }

    private function conexion(bool $verificada): void
    {
        (new ConexionFacturacion)->forceFill([
            'empresa_id' => Empresa::principal()->id, 'base_url' => 'https://8.8.8.8/api/v1', 'api_key' => 'k', 'api_secret' => 's',
            'entorno' => Entorno::Beta, 'verificada_at' => $verificada ? now() : null,
        ])->save();
    }
}
