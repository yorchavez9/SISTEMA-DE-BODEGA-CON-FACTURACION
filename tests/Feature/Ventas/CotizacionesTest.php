<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\EstadoCotizacion;
use App\Modules\Ventas\Models\Cotizacion;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class CotizacionesTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $producto;

    private User $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->producto = $this->producto('Aceite'); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($admin, $this->principal(), $this->producto, Cantidad::de(30), '3', 'Inicial');
        app(CajaService::class)->abrir($this->cajero, Caja::query()->firstOrFail(), Dinero::de(50));
        $this->actingAs($this->cajero);
    }

    public function test_guarda_los_precios_del_momento_sin_tocar_stock_ni_caja(): void
    {
        $cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa', 'telefono' => '987654321']);

        $this->cotizar(['cliente_id' => $cliente->id, 'nota' => 'Entrega el sábado'])->assertOk()->assertJson(['numero' => 'COT-000001']);

        $cotizacion = Cotizacion::query()->with('detalles')->sole();
        $this->assertSame(['10.00', '8.47', '1.53'], [$cotizacion->total, $cotizacion->subtotal, $cotizacion->impuestos]);
        $this->assertSame(today()->addDays(7)->toDateString(), $cotizacion->vence_el->toDateString());
        $this->assertSame(['Aceite', '2.000', '5.00', '10.00'], [$cotizacion->detalles[0]->descripcion, $cotizacion->detalles[0]->cantidad, $cotizacion->detalles[0]->precio_unitario, $cotizacion->detalles[0]->total]);
        $this->assertSame('30.000', $this->existencia($this->producto, $this->principal())->cantidad);
        $this->assertDatabaseCount('ventas', 0);

        // Un cambio de precio posterior no altera lo ofrecido.
        $this->producto->update(['precio_venta' => '6.00']);
        $this->get("/cotizaciones/{$cotizacion->id}/imprimir")->assertOk()->assertSee('COT-000001')->assertSee('5.00')->assertSee('Entrega el sábado')->assertSee('No es comprobante de pago');
        $this->get('/cotizaciones')->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('ventas/cotizaciones')
            ->where('cotizaciones.data.0.estado', 'vigente')->where('cotizaciones.data.0.celular', '51987654321')->where('cotizaciones.data.0.total', '10.00'));
    }

    public function test_valida_como_una_venta(): void
    {
        $this->assertStringContainsString('supera el', (string) $this->cotizar(['lineas' => [$this->linea('2', '9')]])->assertUnprocessable()->json('message'));
        $this->actingAs($this->usuarioConRol(RolBase::Vendedor));
        $this->assertStringContainsString('No tienes permiso para dar descuentos', (string) $this->cotizar(['lineas' => [$this->linea('2', '1')]])->assertUnprocessable()->json('message'));
        $this->actingAs($this->cajero);
        $this->cotizar(['dias' => 0])->assertJsonValidationErrors('dias');
        $this->cotizar(['dias' => 91])->assertJsonValidationErrors('dias');
        $this->cotizar(['lineas' => []])->assertJsonValidationErrors('lineas');
        $this->assertDatabaseCount('cotizaciones', 0);
    }

    public function test_al_cobrarla_queda_vendida_y_no_se_vende_dos_veces(): void
    {
        $id = $this->cotizar()->json('id');

        $carga = $this->postJson("/cotizaciones/{$id}/cargar")->assertOk()->json();
        $this->assertSame([['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => '2.000', 'descuento' => '0.00']], $carga['lineas']);

        $this->vender($id)->assertOk();
        $cotizacion = Cotizacion::query()->findOrFail($id);
        $this->assertSame(EstadoCotizacion::Aceptada, $cotizacion->estado);
        $this->assertSame(Venta::query()->sole()->id, $cotizacion->venta_id);

        $this->assertStringContainsString('vendida', (string) $this->vender($id)->assertUnprocessable()->json('message'));
        $this->postJson("/cotizaciones/{$id}/cargar")->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame('28.000', $this->existencia($this->producto, $this->principal())->cantidad);
    }

    public function test_vencida_o_anulada_ya_no_se_vende(): void
    {
        $vencida = $this->cotizar(['dias' => 1])->json('id');
        $anulada = $this->cotizar()->json('id');

        $this->post("/cotizaciones/{$anulada}/anular")->assertInertiaFlash('toast.type', 'success');
        $this->assertTrue(Auditoria::query()->where('accion', AccionAuditada::CotizacionAnulada)->where('entidad_id', $anulada)->exists());
        $this->post("/cotizaciones/{$anulada}/anular")->assertInertiaFlash('toast.type', 'error');

        $this->travel(2)->days();
        $this->assertStringContainsString('vencida', (string) $this->postJson("/cotizaciones/{$vencida}/cargar")->assertUnprocessable()->json('message'));
        $this->assertStringContainsString('anulada', (string) $this->vender($anulada)->assertUnprocessable()->json('message'));
        $this->assertDatabaseCount('ventas', 0);

        $this->get('/cotizaciones?filtro=vencidas')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('cotizaciones.data', 1)->where('cotizaciones.data.0.estado', 'vencida'));
    }

    public function test_cada_sucursal_ve_las_suyas(): void
    {
        $id = $this->cotizar()->json('id');
        $norte = $this->sucursal();
        $vendedor = $this->usuarioConRol(RolBase::Vendedor);
        $vendedor->sucursales()->sync([$norte->id]);

        $this->actingAs($vendedor);
        $this->get('/cotizaciones')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('cotizaciones.data', 0));
        $this->get("/cotizaciones/{$id}/imprimir")->assertForbidden();
        $this->postJson("/cotizaciones/{$id}/cargar")->assertForbidden();
    }

    /** @param  array<string, mixed>  $cambios */
    private function cotizar(array $cambios = []): TestResponse
    {
        return $this->postJson('/cotizaciones', [
            'sucursal_id' => $this->principal()->id, 'cliente_id' => null, 'dias' => 7, 'nota' => null,
            'lineas' => [$this->linea('2')], ...$cambios,
        ]);
    }

    private function vender(int $cotizacion): TestResponse
    {
        return $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '10',
            'lineas' => [$this->linea('2')], 'cotizacion_id' => $cotizacion,
            'pagos' => [['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => '20', 'referencia' => null]],
        ]);
    }

    /** @return array<string, mixed> */
    private function linea(string $cantidad, string $descuento = '0'): array
    {
        return ['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => $cantidad, 'descuento' => $descuento];
    }
}
