<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class PreciosCantidadTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    private Producto $gaseosa;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
        $this->gaseosa = $this->producto('Gaseosa', datos: ['precio_venta' => '2.50']);
        $this->guardar([['desde' => '12', 'precio' => '2.10'], ['desde' => '6', 'precio' => '2.30']])->assertSessionHasNoErrors();
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->gaseosa, Cantidad::de(100), '1.50', 'Inicial');
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(50));
    }

    public function test_cada_tramo_rige_desde_su_cantidad_solo_en_la_unidad_base(): void
    {
        foreach ([['5', '12.50', '2.50'], ['6', '13.80', '2.30'], ['11', '25.30', '2.30'], ['12', '25.20', '2.10'], ['30', '63.00', '2.10']] as [$cantidad, $total, $precio]) {
            $this->vender([$this->linea($cantidad)], $total)->assertOk();
            $this->assertSame($precio, VentaDetalle::query()->latest('id')->firstOrFail()->precio_unitario, "con {$cantidad}");
        }

        // El pack tiene su propio precio: no se le aplica el de la unidad.
        $pack = $this->gaseosa->presentaciones()->create(['nombre' => 'Pack x 6', 'factor' => '6', 'precio_venta' => '14', 'unidad_id' => UnidadMedida::query()->where('codigo_sunat', 'BX')->value('id')]);
        $this->vender([$this->linea('2', $pack->id)], '28.00')->assertOk();
    }

    public function test_si_el_carrito_tenia_otro_precio_pide_revisarlo(): void
    {
        $this->vender([$this->linea('6')], '15.00')->assertUnprocessable()
            ->assertJsonPath('message', 'Los precios cambiaron: el total ahora es S/ 13.80. Revisa el carrito antes de cobrar.');

        $this->getJson('/vender/productos?texto=Gaseosa')->assertJsonPath('0.escalas', [['desde' => '6.000', 'precio' => '2.30'], ['desde' => '12.000', 'precio' => '2.10']]);
    }

    public function test_mas_cantidad_siempre_cuesta_menos(): void
    {
        $this->guardar([['desde' => '6', 'precio' => '2.50']])->assertSessionHasErrors(['escalas.0.precio' => 'Debe ser menor que S/ 2.50, el precio con menos cantidad.']);
        $this->guardar([['desde' => '6', 'precio' => '2.00'], ['desde' => '12', 'precio' => '2.20']])->assertSessionHasErrors(['escalas.1.precio' => 'Debe ser menor que S/ 2.00, el precio con menos cantidad.']);
        $this->guardar([['desde' => '1', 'precio' => '2.00']])->assertSessionHasErrors(['escalas.0.desde' => 'Desde 2 en adelante: con 1 rige el precio normal.']);
        $this->guardar([['desde' => '6.5', 'precio' => '2.00']])->assertSessionHasErrors(['escalas.0.desde' => 'La unidad del producto no admite decimales.']);
        $this->guardar([['desde' => '6', 'precio' => '2.00'], ['desde' => '6', 'precio' => '1.90']])->assertSessionHasErrors(['escalas.1.desde' => 'Hay dos precios para la misma cantidad.']);
        $this->guardar(array_map(fn (int $desde): array => ['desde' => (string) $desde, 'precio' => (string) (2.5 - $desde / 10)], [2, 3, 4, 5, 6]))
            ->assertSessionHasErrors(['escalas' => 'Usa como máximo 4 precios por cantidad.']);

        $this->assertSame(['2.30', '2.10'], $this->gaseosa->escalas()->pluck('precio')->all());
    }

    public function test_quitarlos_queda_en_el_historial_y_el_excel_no_los_borra(): void
    {
        $this->guardar([])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->gaseosa->escalas()->count());
        $cambio = Auditoria::query()->latest('id')->firstOrFail();
        $this->assertSame('desde 6: S/ 2.30, desde 12: S/ 2.10', $cambio->antes['precios_por_cantidad'] ?? null);
        $this->assertSame('', $cambio->despues['precios_por_cantidad'] ?? null);

        $this->guardar([['desde' => '6', 'precio' => '2.30']]);
        $datos = $this->datosProducto([]);
        unset($datos['escalas']);
        $this->put("/productos/{$this->gaseosa->id}", $datos)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->gaseosa->escalas()->count());
    }

    /** @param  list<array{desde: string, precio: string}>  $escalas */
    private function guardar(array $escalas): TestResponse
    {
        return $this->put("/productos/{$this->gaseosa->id}", $this->datosProducto($escalas));
    }

    /**
     * @param  list<array{desde: string, precio: string}>  $escalas
     * @return array<string, mixed>
     */
    private function datosProducto(array $escalas): array
    {
        return [
            'codigo_interno' => $this->gaseosa->codigo_interno, 'nombre' => 'Gaseosa', 'categoria_id' => '', 'marca' => '',
            'unidad_id' => $this->gaseosa->unidad_id, 'tip_afe_igv' => '10', 'afecto_icbper' => false, 'precio_venta' => '2.50',
            'es_servicio' => false, 'activo' => true, 'codigos' => [], 'presentaciones' => $this->gaseosa->presentaciones()->get()
                ->map(fn ($p) => [...$p->only(['id', 'nombre', 'unidad_id', 'factor', 'precio_venta']), 'codigo' => null])->all(),
            'escalas' => $escalas,
        ];
    }

    /** @return array<string, mixed> */
    private function linea(string $cantidad, ?int $presentacion = null): array
    {
        return ['producto_id' => $this->gaseosa->id, 'presentacion_id' => $presentacion, 'cantidad' => $cantidad, 'descuento' => '0'];
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private function vender(array $lineas, string $total): TestResponse
    {
        return $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => $total, 'lineas' => $lineas,
            'pagos' => [['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => $total, 'referencia' => null]],
        ]);
    }
}
