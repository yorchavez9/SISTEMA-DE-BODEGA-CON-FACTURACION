<?php

namespace Tests\Feature\Compras;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class PedidoSugeridoTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $aceite;

    private Proveedor $proveedor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
        $this->aceite = $this->producto('Aceite');
        $caja = $this->aceite->presentaciones()->create([
            'nombre' => 'Caja x 12', 'factor' => '12', 'precio_venta' => '100',
            'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id'),
        ]);
        $this->proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA', 'telefono' => '987654321']);

        // Dos cajas de doce a S/ 5 la unidad (S/ 141.60 con IGV): 24 en stock.
        $this->post('/compras', [
            'sucursal_id' => $this->principal()->id, 'proveedor_id' => $this->proveedor->id,
            'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => '123', 'fecha' => today()->toDateString(),
            'condicion' => 'credito', 'vence_el' => today()->addDays(30)->toDateString(), 'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
            'lineas' => [['producto_id' => $this->aceite->id, 'presentacion_id' => $caja->id, 'cantidad' => '2', 'importe' => '141.60']],
        ])->assertSessionHasNoErrors();
    }

    public function test_pide_lo_que_se_vende_por_los_dias_a_cubrir_en_cajas_completas(): void
    {
        // En 30 días salieron 66 y volvieron 6: 2 por día. Lo de hace 40 días no cuenta.
        $this->historia($this->aceite, [[-66, 5], [6, 4], [-300, 40]]);
        $arroz = $this->producto('Arroz');
        Existencia::query()->forceCreate(['producto_id' => $arroz->id, 'sucursal_id' => $this->principal()->id, 'cantidad' => '0', 'stock_minimo' => '5']);
        $sobra = $this->producto('Sal');
        Existencia::query()->forceCreate(['producto_id' => $sobra->id, 'sucursal_id' => $this->principal()->id, 'cantidad' => '50', 'stock_minimo' => '5']);

        $this->get('/compras/sugerido')->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('compras/sugerido')
            ->has('productos', 2)
            // Lo agotado va primero, sin proveedor conocido y al menos el mínimo.
            ->where('productos.0.producto', 'Arroz')->where('productos.0.urgencia', 'agotado')
            ->where('productos.0.pedir', '5.000')->where('productos.0.proveedor_id', null)
            // 2 por día × 15 días = 30; hay 24, faltan 6: se pide una caja de 12.
            ->where('productos.1.producto', 'Aceite')->where('productos.1.por_dia', '2.000')->where('productos.1.alcanza', 12)
            ->where('productos.1.pedir', '12.000')->where('productos.1.paquetes', '1')->where('productos.1.presentacion', 'Caja x 12')
            ->where('productos.1.proveedor', 'MAYORISTA SA')->where('productos.1.celular', '51987654321')
            ->where('productos.1.costo', '5.00')->where('productos.1.importe', '60.00'));

        // Con 30 días a cubrir hacen falta 60: 36 más, tres cajas.
        $this->get('/compras/sugerido?cobertura=30')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('productos.1.paquetes', '3')->where('productos.1.pedir', '36.000'));
    }

    public function test_el_maximo_limita_y_el_costo_solo_se_ve_con_permiso(): void
    {
        $this->historia($this->aceite, [[-66, 5], [6, 4]]);
        Existencia::query()->where('producto_id', $this->aceite->id)->update(['stock_maximo' => '20']);
        $this->get('/compras/sugerido')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('productos', 0));

        Existencia::query()->where('producto_id', $this->aceite->id)->update(['stock_maximo' => null]);
        $this->actingAs($this->usuarioConPermisos(Permiso::ComprasGestionar));
        $this->get('/compras/sugerido')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('productos.0.costo', null)->where('productos.0.importe', null));

        $this->get('/compras/sugerido?periodo=7')->assertSessionHasErrors('periodo');
        $this->actingAs($this->usuarioConRol(RolBase::Cajero))->get('/compras/sugerido')->assertForbidden();
    }

    public function test_imprime_el_pedido_de_un_proveedor_sin_costos(): void
    {
        $this->historia($this->aceite, [[-66, 5], [6, 4]]);

        $this->get("/compras/sugerido/imprimir?proveedor={$this->proveedor->id}")->assertOk()
            ->assertSee('MAYORISTA SA')->assertSee('Aceite')->assertSee('1 Caja x 12')->assertDontSee('60.00');
        $this->get('/compras/sugerido/imprimir?proveedor=999')->assertNotFound();
    }

    /** @param  list<array{0: int, 1: int}>  $movimientos  Cantidad (negativa al vender) y hace cuántos días. */
    private function historia(Producto $producto, array $movimientos): void
    {
        foreach ($movimientos as [$cantidad, $dias]) {
            DB::table('movimientos_stock')->insert([
                'producto_id' => $producto->id, 'sucursal_id' => $this->principal()->id, 'user_id' => $this->admin->id,
                'tipo' => $cantidad < 0 ? 'venta' : 'devolucion', 'cantidad' => $cantidad, 'costo_unitario' => 5,
                'saldo_cantidad' => 24, 'saldo_costo' => 5, 'created_at' => now()->subDays($dias),
            ]);
        }
    }
}
