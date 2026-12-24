<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class PosCatalogoTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private User $admin;

    private User $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
    }

    public function test_el_catalogo_llega_por_paginas_sin_repetir(): void
    {
        foreach (range(1, 35) as $numero) {
            $this->producto(sprintf('Producto %02d', $numero));
        }

        $this->actingAs($this->cajero);
        $primera = $this->getJson('/vender/productos?texto=Producto')->assertOk()->assertJsonCount(30)->json('*.id');
        $segunda = $this->getJson('/vender/productos?texto=Producto&pagina=2')->assertOk()->assertJsonCount(5)->json('*.id');

        $this->assertSame([], array_intersect($primera, $segunda));
    }

    public function test_solo_disponibles_omite_lo_agotado_pero_no_los_servicios(): void
    {
        $conStock = $this->producto('Arroz');
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $conStock, Cantidad::de(5), '3', 'Inicial');
        $this->producto('Azúcar');
        $this->producto('Recarga', datos: ['es_servicio' => true]);

        $this->actingAs($this->cajero);
        $nombres = $this->getJson('/vender/productos?disponibles=1')->assertOk()->json('*.nombre');
        sort($nombres);

        $this->assertSame(['Arroz', 'Recarga'], $nombres);
        $this->assertCount(3, $this->getJson('/vender/productos')->json());
    }

    public function test_la_foto_se_reduce_y_la_ve_quien_vende(): void
    {
        Storage::fake('local');
        $producto = $this->producto('Aceite');

        $this->actingAs($this->cajero)
            ->post("/productos/{$producto->id}/imagen", ['imagen' => UploadedFile::fake()->image('a.jpg', 1200, 800)])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post("/productos/{$producto->id}/imagen", ['imagen' => UploadedFile::fake()->image('a.jpg', 1200, 800)])
            ->assertRedirect()->assertInertiaFlash('toast.type', 'success');

        $ruta = (string) $producto->refresh()->imagen_path;
        $this->assertStringEndsWith('.webp', $ruta);
        [$ancho, $alto] = (array) getimagesizefromstring((string) Storage::disk('local')->get($ruta));
        $this->assertSame([480, 320], [$ancho, $alto]);

        $this->actingAs($this->cajero);
        $url = $this->getJson('/vender/productos')->assertOk()->json('0.imagen');
        $this->assertSame($producto->urlImagen(), $url);
        $this->get((string) $url)->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($this->admin)->delete("/productos/{$producto->id}/imagen")->assertRedirect();
        $this->assertNull($producto->refresh()->imagen_path);
        Storage::disk('local')->assertMissing($ruta);
    }

    public function test_rechaza_lo_que_no_es_imagen(): void
    {
        Storage::fake('local');
        $producto = $this->producto('Aceite');

        $this->actingAs($this->admin)
            ->post("/productos/{$producto->id}/imagen", ['imagen' => UploadedFile::fake()->create('a.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('imagen');
        $this->assertNull($producto->refresh()->imagen_path);
    }

    public function test_el_desglose_del_carrito_coincide_con_el_cobro(): void
    {
        $aceite = $this->producto('Aceite'); // S/ 5.00, gravado

        $this->actingAs($this->cajero)->postJson('/vender/importes', [
            'lineas' => [['producto_id' => $aceite->id, 'presentacion_id' => null, 'cantidad' => '2', 'descuento' => '0']],
        ])->assertOk()->assertJson([
            'bruto' => '10.00', 'base' => '8.47', 'impuesto' => '1.53', 'icbper' => '0.00', 'total' => '10.00', 'separa_igv' => true,
        ]);

        // El arroz pilado paga IVAP: se muestra aparte del IGV.
        $arroz = $this->producto('Arroz pilado', 'KGM', ['tip_afe_igv' => AfectacionIgv::Ivap, 'precio_venta' => '4.30']);
        $this->postJson('/vender/importes', ['lineas' => [
            ['producto_id' => $aceite->id, 'presentacion_id' => null, 'cantidad' => '2', 'descuento' => '0'],
            ['producto_id' => $arroz->id, 'presentacion_id' => null, 'cantidad' => '2.5', 'descuento' => '0'],
        ]])->assertOk()->assertJson(['impuesto' => '1.94', 'igv' => '1.53', 'ivap' => '0.41', 'ivap_tasa' => '4', 'total' => '20.75'])
            ->assertJsonPath('aviso_ivap', fn (?string $aviso): bool => str_contains((string) $aviso, 'comprobante aparte'));
        $this->postJson('/vender/importes', ['lineas' => [['producto_id' => $arroz->id, 'presentacion_id' => null, 'cantidad' => '1', 'descuento' => '0']]])
            ->assertJsonPath('aviso_ivap', null);

        Empresa::principal()->update(['regimen' => Regimen::NuevoRus, 'igv_tasa' => '0.00']);
        $this->postJson('/vender/importes', ['lineas' => []])->assertOk()->assertJson(['total' => '0.00', 'separa_igv' => false]);
    }
}
