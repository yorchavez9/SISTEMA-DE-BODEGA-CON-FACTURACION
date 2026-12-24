<?php

namespace Tests\Feature\Catalogo;

use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ProductosTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
    }

    public function test_crea_un_producto_con_codigos_presentaciones_y_marca_nueva(): void
    {
        $this->post('/productos', $this->datos())->assertSessionHasNoErrors();

        $producto = Producto::query()->with(['marca', 'presentaciones.codigos'])->firstOrFail();
        $this->assertMatchesRegularExpression('/^P\d{5}$/', (string) $producto->codigo_interno);
        $this->assertSame('Gloria', $producto->marca?->nombre);
        $this->assertSame('24.000', $producto->presentaciones[0]->factor);
        $this->assertSame('7751', $producto->presentaciones[0]->codigos[0]->codigo);

        foreach (['leche', '7750', '7751', $producto->codigo_interno] as $texto) {
            $this->getJson("/productos/buscar?texto={$texto}")->assertOk()->assertJsonCount(1)->assertJsonPath('0.disponible', '0.000');
        }

        $this->getJson('/productos/buscar?texto=%25')->assertJsonCount(0);
        $this->get('/actividad')->assertSee('Producto creado');
    }

    public function test_la_detraccion_usa_el_catalogo_de_sunat_y_pide_el_porcentaje(): void
    {
        $this->post('/productos', $this->datos(['detraccion_codigo' => '999', 'detraccion_porcentaje' => '10']))->assertSessionHasErrors('detraccion_codigo');
        $this->post('/productos', $this->datos(['detraccion_codigo' => '023', 'detraccion_porcentaje' => '']))->assertSessionHasErrors('detraccion_porcentaje');
        $this->post('/productos', $this->datos(['detraccion_codigo' => '023', 'detraccion_porcentaje' => '4']))->assertSessionHasNoErrors();

        $producto = Producto::query()->firstOrFail();
        $this->assertSame(['023', '4.00'], [$producto->detraccion_codigo, $producto->detraccion_porcentaje]);

        // Al quitar el bien, no queda el porcentaje suelto.
        $this->put("/productos/{$producto->id}", $this->datos(['detraccion_codigo' => '', 'detraccion_porcentaje' => '4']))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$producto->refresh()->detraccion_codigo, $producto->detraccion_porcentaje]);
    }

    public function test_al_editar_conserva_las_presentaciones_y_quita_las_eliminadas(): void
    {
        $this->post('/productos', $this->datos());
        $producto = Producto::query()->firstOrFail();
        $caja = $producto->presentaciones()->firstOrFail();
        $nueva = ['nombre' => 'Six pack', 'unidad_id' => $this->unidad('PK'), 'factor' => '6', 'precio_venta' => '23'];

        $this->put("/productos/{$producto->id}", $this->datos(['presentaciones' => [['id' => $caja->id, ...$this->caja(['precio_venta' => '92'])], $nueva]]))->assertSessionHasNoErrors();
        $this->assertSame('92.00', $caja->refresh()->precio_venta);
        $this->assertSame(2, $producto->presentaciones()->count());
        $this->assertNotNull($producto->refresh()->codigo_interno);

        $this->put("/productos/{$producto->id}", $this->datos(['codigos' => [], 'presentaciones' => []]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('producto_presentaciones', 0);
        $this->assertDatabaseCount('producto_codigos', 0);

        // La presentación de otro producto no se puede tomar.
        $ajena = $this->producto('Otro')->presentaciones()->create($nueva);
        $this->put("/productos/{$producto->id}", $this->datos(['presentaciones' => [['id' => $ajena->id, ...$this->caja()]]]))->assertSessionHasErrors('presentaciones.0.id');
    }

    public function test_un_codigo_no_puede_llevar_a_dos_productos(): void
    {
        $this->post('/productos', $this->datos(['codigo_interno' => 'lec-1']))->assertSessionHasNoErrors();
        $otro = ['codigos' => [], 'presentaciones' => [], 'nombre' => 'Otra leche'];

        $this->post('/productos', $this->datos([...$otro, 'codigos' => ['7750']]))->assertSessionHasErrors('codigos.0');
        $this->post('/productos', $this->datos([...$otro, 'codigos' => ['LEC-1']]))->assertSessionHasErrors('codigos.0');
        $this->post('/productos', $this->datos([...$otro, 'codigo_interno' => '7751']))->assertSessionHasErrors('codigo_interno');
        $this->post('/productos', $this->datos([...$otro, 'codigos' => ['88', '88']]))->assertSessionHasErrors(['codigos.0', 'codigos.1']);

        $this->assertDatabaseCount('productos', 1);
    }

    public function test_exige_tratamiento_del_igv_precio_y_factor_validos(): void
    {
        $this->post('/productos', $this->datos(['tip_afe_igv' => '']))->assertSessionHasErrors('tip_afe_igv');
        $this->post('/productos', $this->datos(['precio_venta' => '0']))->assertSessionHasErrors('precio_venta');
        $this->post('/productos', $this->datos(['precio_venta' => '1.234']))->assertSessionHasErrors('precio_venta');

        foreach (['0', '-1', '1.5'] as $factor) {
            $this->post('/productos', $this->datos(['presentaciones' => [$this->caja(['factor' => $factor])]]))->assertSessionHasErrors('presentaciones.0.factor');
        }
    }

    public function test_con_movimientos_no_cambia_de_unidad(): void
    {
        $producto = $this->producto();
        app(RegistrarMovimiento::class)->entrada($this->usuarioConRol(RolBase::Administrador), $this->principal(), $producto, Cantidad::de(1), '1', 'Inicial');

        $this->put("/productos/{$producto->id}", $this->datos(['unidad_id' => $this->unidad('KGM')]))->assertInertiaFlash('toast.type', 'error');
        $this->put("/productos/{$producto->id}", $this->datos())->assertInertiaFlash('toast.type', 'success');
    }

    public function test_las_categorias_tienen_dos_niveles_y_filtran_sus_subcategorias(): void
    {
        $this->post('/categorias', ['nombre' => 'Lácteos', 'activo' => true])->assertSessionHasNoErrors();
        $padre = Categoria::query()->firstOrFail();
        $this->post('/categorias', ['nombre' => 'Leches', 'parent_id' => $padre->id, 'activo' => true])->assertSessionHasNoErrors();
        $hija = Categoria::query()->where('parent_id', $padre->id)->firstOrFail();

        $this->post('/categorias', ['nombre' => 'Lácteos', 'activo' => true])->assertSessionHasErrors('nombre');
        $this->post('/categorias', ['nombre' => 'Nieta', 'parent_id' => $hija->id, 'activo' => true])->assertSessionHasErrors('parent_id');
        $otra = Categoria::query()->create(['nombre' => 'Bebidas']);
        $this->put("/categorias/{$padre->id}", ['nombre' => 'Lácteos', 'parent_id' => $otra->id, 'activo' => true])->assertInertiaFlash('toast.type', 'error');

        $this->producto('Leche', datos: ['categoria_id' => $hija->id]);
        $this->producto('Agua');
        $this->get("/productos?categoria={$padre->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->has('productos.data', 1)->where('productos.data.0.categoria', 'Lácteos › Leches'));
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'codigo_interno' => '', 'nombre' => 'Leche evaporada', 'categoria_id' => '', 'marca' => 'Gloria',
            'unidad_id' => $this->unidad('NIU'), 'tip_afe_igv' => '10', 'afecto_icbper' => false, 'precio_venta' => '4.20',
            'es_servicio' => false, 'activo' => true, 'codigos' => ['7750'], 'presentaciones' => [$this->caja()],
            ...$cambios,
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function caja(array $cambios = []): array
    {
        return ['nombre' => 'Caja x 24', 'unidad_id' => $this->unidad('BX'), 'factor' => '24', 'precio_venta' => '95', 'codigo' => '7751', ...$cambios];
    }

    private function unidad(string $codigo): int
    {
        return (int) UnidadMedida::query()->where('codigo_sunat', $codigo)->value('id');
    }
}
