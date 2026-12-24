<?php

namespace Tests\Feature\Catalogo;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class PreciosSucursalTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $aceite;

    private Presentacion $caja;

    private Sucursal $norte;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
        $this->norte = $this->sucursal();
        $this->aceite = $this->producto('Aceite', datos: ['codigo_interno' => 'ACE1']); // S/ 5.00
        $this->caja = $this->aceite->presentaciones()->create([
            'nombre' => 'Caja x 12', 'factor' => '12', 'precio_venta' => '55',
            'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id'),
        ]);
        $this->aceite->escalas()->create(['desde' => '6', 'precio' => '4.80']);
    }

    public function test_guarda_solo_los_precios_distintos_al_catalogo_y_los_anota(): void
    {
        $this->getJson("/productos/{$this->aceite->id}/precios")->assertOk()
            ->assertJsonCount(2, 'sucursales')->assertJsonCount(2, 'filas')->assertJsonPath('filas.1.general', '55.00');

        $this->guardar([
            ['sucursal_id' => $this->principal()->id, 'presentacion_id' => null, 'precio' => '5'], // igual: no se guarda
            ['sucursal_id' => $this->principal()->id, 'presentacion_id' => $this->caja->id, 'precio' => '54.5'],
            ['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '4.50'],
        ])->assertOk()->assertJsonPath('mensaje', 'Precios por sucursal guardados.');

        $this->assertDatabaseCount('precios_sucursal', 2);
        $this->assertDatabaseHas('precios_sucursal', ['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '4.50']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'producto.actualizado', 'entidad_id' => $this->aceite->id]);
        // El precio del catálogo no cambia.
        $this->assertSame('5.00', $this->aceite->refresh()->precio_venta);

        // Vaciar todo vuelve al precio del catálogo.
        $this->guardar([])->assertOk()->assertJsonPath('mensaje', 'Todas las sucursales venden al precio del catálogo.');
        $this->assertDatabaseCount('precios_sucursal', 0);
    }

    public function test_rechaza_presentaciones_ajenas_repetidos_y_sin_permiso(): void
    {
        $ajena = $this->producto('Arroz')->presentaciones()->create([
            'nombre' => 'Saco', 'factor' => '50', 'precio_venta' => '150',
            'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id'),
        ]);

        $this->guardar([['sucursal_id' => $this->norte->id, 'presentacion_id' => $ajena->id, 'precio' => '140']])
            ->assertUnprocessable()->assertJsonValidationErrors('precios.0.presentacion_id');
        $this->guardar([
            ['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '4'],
            ['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '6'],
        ])->assertUnprocessable()->assertJsonValidationErrors('precios');
        $this->guardar([['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '0']])
            ->assertUnprocessable()->assertJsonValidationErrors('precios.0.precio');

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->guardar([])->assertForbidden();
    }

    public function test_cada_encargado_fija_precios_solo_en_sus_sucursales(): void
    {
        $this->guardar([['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '6']])->assertOk();
        // Trabaja solo en la principal: no ve ni cambia los precios de Norte.
        $this->actingAs($this->usuarioConPermisos(Permiso::ProductosVer, Permiso::ProductosGestionar));

        $this->getJson("/productos/{$this->aceite->id}/precios")->assertJsonCount(1, 'sucursales');
        $this->guardar([['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '1']])->assertJsonValidationErrors('precios.0.sucursal_id');
        // Guardar lo suyo no borra el precio que puso el administrador en Norte.
        $this->guardar([])->assertOk();
        $this->assertDatabaseHas('precios_sucursal', ['sucursal_id' => $this->norte->id, 'precio' => '6.00']);
    }

    public function test_el_punto_de_venta_y_el_cobro_usan_el_precio_de_la_sucursal(): void
    {
        $this->guardar([
            ['sucursal_id' => $this->principal()->id, 'presentacion_id' => null, 'precio' => '4.50'],
            ['sucursal_id' => $this->principal()->id, 'presentacion_id' => $this->caja->id, 'precio' => '50'],
        ])->assertOk();

        // El tramo de S/ 4.80 ya no rebaja nada en esta sucursal: deja de aplicar.
        $this->getJson("/vender/productos?ids[]={$this->aceite->id}")->assertOk()
            ->assertJsonPath('0.precio', '4.50')->assertJsonPath('0.escalas', [])
            ->assertJsonPath('0.presentaciones.0.precio', '50.00');
        // La etiqueta lleva el precio de la sucursal donde se imprime.
        $this->get("/productos/etiquetas?lineas={$this->aceite->id}x1&formato=rollo-50x25&precio=1")
            ->assertOk()->assertSee('S/ 4.50')->assertDontSee('S/ 5.00');

        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->aceite, Cantidad::de(30), '3', 'Inicial');
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        app(CajaService::class)->abrir($cajero, Caja::query()->firstOrFail(), Dinero::de(50));
        $this->actingAs($cajero);

        // 6 a S/ 4.50 y una caja a S/ 50.
        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '77',
            'lineas' => [
                ['producto_id' => $this->aceite->id, 'presentacion_id' => null, 'cantidad' => '6', 'descuento' => '0'],
                ['producto_id' => $this->aceite->id, 'presentacion_id' => $this->caja->id, 'cantidad' => '1', 'descuento' => '0'],
            ],
            'pagos' => [['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => '77', 'referencia' => null]],
        ])->assertOk()->assertJson(['total' => '77.00']);

        $this->assertSame(['4.50', '50.00'], Venta::query()->firstOrFail()->detalles()->orderBy('id')->pluck('precio_unitario')->all());
        $this->assertSame('5.00', $this->aceite->refresh()->precio_venta);
    }

    public function test_en_otra_sucursal_sigue_el_catalogo_y_sus_tramos(): void
    {
        $this->guardar([['sucursal_id' => $this->norte->id, 'presentacion_id' => null, 'precio' => '6']])->assertOk();

        $this->getJson("/vender/productos?ids[]={$this->aceite->id}")->assertOk()
            ->assertJsonPath('0.precio', '5.00')->assertJsonPath('0.escalas.0.precio', '4.80');
        $this->postJson('/vender/importes', ['lineas' => [['producto_id' => $this->aceite->id, 'presentacion_id' => null, 'cantidad' => '6', 'descuento' => '0']]])
            ->assertOk()->assertJsonPath('total', '28.80');
    }

    /**
     * @param  list<array<string, mixed>>  $precios
     * @return TestResponse<Response>
     */
    private function guardar(array $precios): TestResponse
    {
        return $this->putJson("/productos/{$this->aceite->id}/precios", ['precios' => $precios]);
    }
}
