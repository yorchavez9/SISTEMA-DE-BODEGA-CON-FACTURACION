<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\RecordatorioDeuda;
use App\Support\Cantidad;
use App\Support\Celular;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class RecordatoriosTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $cajero;

    private Producto $arroz;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype, 'nombre_comercial' => 'Bodega Rosita']);
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->arroz = $this->producto('Arroz'); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($admin, $this->principal(), $this->arroz, Cantidad::de(50), '3', 'Inicial');
        app(CajaService::class)->abrir($this->cajero, Caja::query()->firstOrFail(), Dinero::de(50));
        $this->actingAs($this->cajero);
    }

    public function test_reconoce_celulares_del_peru(): void
    {
        $this->assertSame('51987654321', Celular::internacional('987 654 321'));
        $this->assertSame('51987654321', Celular::internacional('+51 987-654-321'));
        $this->assertNull(Celular::internacional('01 4251234'));
        $this->assertNull(Celular::internacional(null));
    }

    public function test_filtra_vencidos_y_anota_cada_recordatorio(): void
    {
        $vecina = $this->fiar('Vecina', '987654321', 2, 0);
        $profe = $this->fiar('Profe', null, 1, 20);
        $this->fiar('Tío', null, 1, 3);
        $this->travel(5)->days();

        $this->get('/fiados?ver=vencidos')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('negocio', 'Bodega Rosita')->has('clientes.data', 2)
            ->where('clientes.data.0.nombre', 'Tío')->where('clientes.data.1.nombre', 'Vecina')
            ->where('clientes.data.1.celular', '51987654321')->where('clientes.data.1.recordado', null)->etc());
        $this->get('/fiados?ver=por_vencer')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('clientes.data', 0)->etc());
        $this->travel(10)->days();
        $this->get('/fiados?ver=por_vencer')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('clientes.data', 1)->where('clientes.data.0.nombre', 'Profe')->etc());

        $this->postJson("/fiados/{$vecina->id}/recordatorios", ['canal' => 'whatsapp'])->assertOk()->assertJsonPath('canal', 'por WhatsApp');
        $this->postJson("/fiados/{$profe->id}/recordatorios", ['canal' => 'sms'])->assertUnprocessable();
        $this->assertDatabaseHas('recordatorios_deuda', ['cliente_id' => $vecina->id, 'canal' => 'whatsapp', 'deuda' => '10.00', 'user_id' => $this->cajero->id]);
        $this->get('/fiados?buscar=Vecina')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('clientes.data.0.recordado.canal', 'por WhatsApp')->etc());
    }

    public function test_el_estado_de_cuenta_lista_lo_pendiente(): void
    {
        $vecina = $this->fiar('Vecina', null, 2, 0);
        $this->fiar('Vecina', null, 1, 10, $vecina);

        $this->get("/fiados/{$vecina->id}/estado")->assertOk()
            ->assertSee('ESTADO DE CUENTA')->assertSee('No es comprobante de pago')->assertSee('S/ 15.00');

        $sinDeuda = Cliente::query()->create(['nombre' => 'Al día', 'limite_credito' => '100']);
        $this->get("/fiados/{$sinDeuda->id}/estado")->assertNotFound();
        $this->postJson("/fiados/{$sinDeuda->id}/recordatorios", ['canal' => 'copiado'])->assertJsonValidationErrors(['canal' => 'Al día ya no debe nada.']);
        $this->assertSame(0, RecordatorioDeuda::query()->count());
    }

    public function test_el_inicio_avisa_de_los_fiados_vencidos(): void
    {
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('panel.fiados', null)->etc());

        $this->fiar('Vecina', null, 3, 1);
        $this->travel(3)->days();

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('panel.fiados.clientes', 1)->where('panel.fiados.monto', '15.00')->etc());
    }

    public function test_los_plazos_y_el_mensaje_se_configuran(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $datos = ['dias_fiado' => 15, 'dias_por_vencer' => 10, 'mensaje_cobro' => "Hola {cliente}, debe {deuda}.\r\n{detalle}"];

        $this->put('/configuracion/avisos', [...$datos, 'mensaje_cobro' => 'Hola {cliente}'])->assertSessionHasErrors(['mensaje_cobro' => 'Incluye {deuda} para que el cliente sepa cuánto debe.']);
        $this->put('/configuracion/avisos', [...$datos, 'dias_fiado' => 0])->assertSessionHasErrors('dias_fiado');
        $this->put('/configuracion/avisos', $datos)->assertSessionHasNoErrors();

        $mensaje = "Hola {cliente}, debe {deuda}.\n{detalle}";
        $this->assertSame(['dias_fiado' => 15, 'dias_por_vencer' => 10, 'mensaje_cobro' => $mensaje], Configuracion::avisos());
        $this->get('/fiados')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('plantilla', $mensaje)->etc());
        $this->get('/vencimientos')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('dias', 10)->etc());
        $this->get('/vender')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('preferencias.vence_el', today()->addDays(15)->toDateString())->etc());

        $this->actingAs($this->cajero)->put('/configuracion/avisos', $datos)->assertForbidden();
    }

    private function fiar(string $nombre, ?string $telefono, int $cantidad, int $dias, ?Cliente $cliente = null): Cliente
    {
        $cliente ??= Cliente::query()->create(['nombre' => $nombre, 'telefono' => $telefono, 'limite_credito' => '500']);
        $total = (string) Dinero::de($cantidad * 5);
        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => $cliente->id, 'tipo_documento' => '00',
            'modo_envio' => null, 'credito' => true, 'vence_el' => today()->addDays($dias)->toDateString(), 'total' => $total,
            'lineas' => [['producto_id' => $this->arroz->id, 'presentacion_id' => null, 'cantidad' => (string) $cantidad, 'descuento' => '0']],
            'pagos' => [],
        ])->assertOk();

        return $cliente;
    }
}
