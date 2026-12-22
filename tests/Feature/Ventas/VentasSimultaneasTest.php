<?php

namespace Tests\Feature\Ventas;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class VentasSimultaneasTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    /**
     * Sin transacción de prueba: los otros procesos deben ver los datos.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    public function test_dos_cajas_no_venden_la_misma_ultima_unidad_y_un_doble_clic_no_cobra_dos_veces(): void
    {
        [$ana, $luis] = User::factory()->count(2)->create()->all();
        $producto = $this->producto();
        $segunda = Caja::query()->create(['sucursal_id' => $this->principal()->id, 'nombre' => 'Caja 2'])->refresh();

        try {
            app(CajaService::class)->abrir($ana, Caja::query()->orderBy('id')->firstOrFail(), Dinero::cero());
            app(CajaService::class)->abrir($luis, $segunda, Dinero::cero());
            $this->abastecer($ana, $producto->id);

            $salidas = $this->aLaVez($producto->id, [[$ana, (string) Str::uuid()], [$luis, (string) Str::uuid()]]);
            $this->assertSame(1, count(array_keys($salidas, 'agotado', true)), implode(' | ', $salidas));
            $this->assertSame(1, DB::table('ventas')->count());

            // Dos unidades y el mismo carrito enviado tres veces a la vez.
            $this->abastecer($ana, $producto->id, 2);
            $uuid = (string) Str::uuid();
            $salidas = $this->aLaVez($producto->id, [[$ana, $uuid], [$ana, $uuid], [$ana, $uuid]]);
            $this->assertCount(1, array_unique($salidas), implode(' | ', $salidas));
            $this->assertSame(2, DB::table('ventas')->count());
            $this->assertSame('1.000', $this->existencia($producto, $this->principal())->cantidad);
        } finally {
            foreach (['movimientos_caja', 'venta_pagos', 'venta_detalles', 'ventas', 'sesiones_caja', 'movimientos_stock', 'existencias', 'productos', 'auditorias'] as $tabla) {
                DB::table($tabla)->delete();
            }

            $segunda->delete();
            DB::table('users')->whereIn('id', [$ana->id, $luis->id])->delete();
        }
    }

    public function test_las_boletas_simultaneas_no_repiten_ni_saltan_numeros(): void
    {
        [$ana, $luis] = User::factory()->count(2)->create()->all();
        $producto = $this->producto();
        $segunda = Caja::query()->create(['sucursal_id' => $this->principal()->id, 'nombre' => 'Caja 2'])->refresh();

        try {
            ApiSunatFalsa::activar();
            ApiSunatFalsa::series($this->principal());
            app(CajaService::class)->abrir($ana, Caja::query()->orderBy('id')->firstOrFail(), Dinero::cero());
            app(CajaService::class)->abrir($luis, $segunda, Dinero::cero());
            // Una se queda sin stock: tampoco debe gastar un número.
            $this->abastecer($ana, $producto->id, 4);

            $salidas = $this->aLaVez($producto->id, [[$ana, (string) Str::uuid()], [$luis, (string) Str::uuid()], [$ana, (string) Str::uuid()], [$luis, (string) Str::uuid()], [$ana, (string) Str::uuid()]], 'boleta');

            $this->assertCount(1, array_keys($salidas, 'agotado', true), implode(' | ', $salidas));
            $this->assertSame([1, 2, 3, 4], DB::table('comprobantes')->orderBy('correlativo')->pluck('correlativo')->all());
            $this->assertSame(4, DB::table('comprobantes')->distinct()->count('venta_id'));
            $this->assertSame(4, (int) DB::table('series')->where('serie', 'B001')->value('ultimo_correlativo'));
        } finally {
            foreach (['comprobante_eventos', 'comprobantes', 'series', 'conexiones_facturacion', 'movimientos_caja', 'venta_pagos', 'venta_detalles', 'ventas', 'sesiones_caja', 'movimientos_stock', 'existencias', 'productos', 'auditorias'] as $tabla) {
                DB::table($tabla)->delete();
            }

            DB::table('empresas')->update(['sincronizada_at' => null]);
            $segunda->delete();
            DB::table('users')->whereIn('id', [$ana->id, $luis->id])->delete();
        }
    }

    private function abastecer(User $usuario, int $producto, int $cantidad = 1): void
    {
        app(RegistrarMovimiento::class)->entrada($usuario, $this->principal(), Producto::query()->whereKey($producto)->firstOrFail(), Cantidad::de($cantidad), '1', 'Prueba');
    }

    /**
     * @param  list<array{User, string}>  $envios
     * @return list<string>
     */
    private function aLaVez(int $producto, array $envios, string $documento = 'nota'): array
    {
        $resultados = Process::pool(function (Pool $pool) use ($producto, $envios, $documento): void {
            foreach ($envios as [$usuario, $uuid]) {
                $pool->path(base_path())
                    ->env(['APP_ENV' => 'testing', 'QUEUE_CONNECTION' => 'null', 'DB_DATABASE' => DB::connection()->getDatabaseName()])
                    ->command([PHP_BINARY, 'tests/Soporte/venta_simultanea.php', (string) $usuario->id, (string) $producto, $uuid, $documento]);
            }
        })->start()->wait();

        return array_map(function (int $indice) use ($resultados): string {
            $this->assertSame(0, $resultados[$indice]->exitCode(), $resultados[$indice]->output().$resultados[$indice]->errorOutput());

            return trim($resultados[$indice]->output());
        }, array_keys($envios));
    }
}
