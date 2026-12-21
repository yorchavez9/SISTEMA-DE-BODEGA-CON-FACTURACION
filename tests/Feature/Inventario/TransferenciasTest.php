<?php

namespace Tests\Feature\Inventario;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class TransferenciasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private Producto $producto;

    private Sucursal $norte;

    protected function setUp(): void
    {
        parent::setUp();

        $usuario = $this->usuarioConRol(RolBase::Administrador);
        $this->producto = $this->producto();
        $this->norte = $this->sucursal();
        app(RegistrarMovimiento::class)->entrada($usuario, $this->principal(), $this->producto, Cantidad::de(10), '2', 'Inicial');
        $this->actingAs($usuario);
    }

    public function test_el_stock_sale_al_enviar_y_entra_con_su_costo_al_recibir(): void
    {
        $transferencia = $this->enviar('6');
        $this->assertSame('4.000', $this->existencia($this->producto, $this->principal())->cantidad);
        $this->assertDatabaseMissing('existencias', ['sucursal_id' => $this->norte->id]);

        // Desde el origen no se puede recibir.
        $this->recibir($transferencia, '6')->assertForbidden();

        $this->put('/sucursal-activa', ['sucursal' => $this->norte->id]);
        $this->post("/transferencias/{$transferencia->id}/anular")->assertForbidden();
        $this->recibir($transferencia, '7')->assertInertiaFlash('toast.type', 'error');
        $this->recibir($transferencia, '5')->assertInertiaFlash('toast.type', 'error');
        $this->recibir($transferencia, '5', 'Una llegó rota')->assertInertiaFlash('toast.type', 'success');
        $this->recibir($transferencia, '5', 'Una llegó rota')->assertInertiaFlash('toast.type', 'error');

        $existencia = $this->existencia($this->producto, $this->norte);
        $this->assertSame(['5.000', '2.000000'], [$existencia->cantidad, $existencia->costo_promedio]);
        $this->assertDatabaseHas('movimientos_stock', ['tipo' => 'transferencia_recibida', 'origen_tipo' => 'transferencia', 'origen_id' => $transferencia->id]);
        $this->artisan('inventario:verificar')->assertSuccessful();
    }

    public function test_al_anular_el_stock_vuelve_una_sola_vez(): void
    {
        $transferencia = $this->enviar('6');

        $this->post("/transferencias/{$transferencia->id}/anular")->assertInertiaFlash('toast.type', 'success');
        $this->post("/transferencias/{$transferencia->id}/anular")->assertInertiaFlash('toast.type', 'error');

        $this->assertSame('10.000', $this->existencia($this->producto, $this->principal())->cantidad);
    }

    public function test_no_se_envia_mas_de_lo_que_hay_ni_a_la_misma_sucursal(): void
    {
        $this->post('/transferencias', $this->datos('11'))->assertInertiaFlash('toast.type', 'error');
        $this->post('/transferencias', [...$this->datos('1'), 'destino_id' => $this->principal()->id])->assertInertiaFlash('toast.type', 'error');
        $this->post('/transferencias', [...$this->datos('1'), 'lineas' => []])->assertSessionHasErrors('lineas');

        $this->assertDatabaseCount('transferencias', 0);
        $this->assertSame('10.000', $this->existencia($this->producto, $this->principal())->cantidad);
    }

    private function enviar(string $cantidad): Transferencia
    {
        $this->post('/transferencias', $this->datos($cantidad))->assertInertiaFlash('toast.type', 'success');

        return Transferencia::query()->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function datos(string $cantidad): array
    {
        return [
            'sucursal_id' => $this->principal()->id,
            'destino_id' => $this->norte->id,
            'lineas' => [['producto_id' => $this->producto->id, 'cantidad' => $cantidad]],
        ];
    }

    /** @return TestResponse<Response> */
    private function recibir(Transferencia $transferencia, string $cantidad, ?string $motivo = null): TestResponse
    {
        return $this->post("/transferencias/{$transferencia->id}/recibir", [
            'detalles' => [['id' => $transferencia->detalles()->value('id'), 'cantidad' => $cantidad, 'motivo' => $motivo]],
        ]);
    }
}
