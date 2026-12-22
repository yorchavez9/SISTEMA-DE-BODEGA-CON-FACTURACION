<?php

namespace Tests\Feature;

use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use App\Rules\Ruc;
use App\Support\Dinero;
use Database\Seeders\Demo\CatalogoDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_carga_un_catalogo_con_stock_listo_para_vender_y_no_se_duplica(): void
    {
        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $admin = $this->usuarioConRol(RolBase::Administrador);

        $this->seed(DemoSeeder::class);
        $conteo = [Producto::query()->count(), Existencia::query()->sum('cantidad'), Cliente::query()->count(), Proveedor::query()->count()];
        $this->seed(DemoSeeder::class);

        $this->assertSame($conteo, [Producto::query()->count(), Existencia::query()->sum('cantidad'), Cliente::query()->count(), Proveedor::query()->count()]);
        $this->assertSame(51, $conteo[0]);
        $this->assertTrue(Cliente::query()->where('tipo_doc', '6')->pluck('num_doc')->every(fn (string $ruc): bool => Ruc::esValido($ruc)));
        $this->assertSame(CatalogoDemoSeeder::codigoDeBarras(1), Producto::query()->where('nombre', 'Arroz extra Costeño 750 g')->firstOrFail()->codigos()->value('codigo'));

        // Una venta con presentación, producto a granel, precio por cantidad y bolsa con ICBPER.
        app(CajaService::class)->abrir($admin, Caja::query()->firstOrFail(), Dinero::de(50));
        $leche = Producto::query()->where('nombre', 'Leche evaporada Gloria 400 g')->firstOrFail();
        $sixPack = Presentacion::query()->where('producto_id', $leche->id)->where('nombre', 'Paquete x 6')->firstOrFail();
        $azucar = Producto::query()->where('nombre', 'Azúcar rubia a granel')->firstOrFail();
        $gaseosa = Producto::query()->where('nombre', 'Gaseosa Inca Kola 500 ml')->firstOrFail();
        $bolsa = Producto::query()->where('nombre', 'Bolsa plástica mediana')->firstOrFail();

        $this->actingAs($admin)->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => Sucursal::query()->where('cod_local', '0000')->value('id'), 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => '45.30',
            'lineas' => [
                ['producto_id' => $leche->id, 'presentacion_id' => $sixPack->id, 'cantidad' => '1', 'descuento' => '0'],
                ['producto_id' => $azucar->id, 'presentacion_id' => null, 'cantidad' => '1.5', 'descuento' => '0'],
                ['producto_id' => $gaseosa->id, 'presentacion_id' => null, 'cantidad' => '6', 'descuento' => '0'],
                ['producto_id' => $bolsa->id, 'presentacion_id' => null, 'cantidad' => '1', 'descuento' => '0'],
            ],
            'pagos' => [['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => '50', 'referencia' => null]],
        ])->assertOk();

        $this->assertDatabaseHas('ventas', ['total' => '45.30']);
        $this->assertSame('54.000', Existencia::query()->where('producto_id', $leche->id)->value('cantidad'));
        // Sale primero el lote que vence antes.
        $this->assertSame('9.000', Lote::query()->where('producto_id', $leche->id)->where('codigo', 'DEMO-A')->value('cantidad'));
        $this->assertSame('38.500', Existencia::query()->where('producto_id', $azucar->id)->value('cantidad'));
    }

    public function test_no_carga_nada_en_produccion(): void
    {
        $this->usuarioConRol(RolBase::Administrador);
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Producto::query()->count());
    }
}
