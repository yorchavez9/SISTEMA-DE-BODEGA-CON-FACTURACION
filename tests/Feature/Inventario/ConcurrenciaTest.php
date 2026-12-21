<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Support\Cantidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ConcurrenciaTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    /**
     * Sin transacción de prueba: los otros procesos deben ver los datos.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    public function test_procesos_simultaneos_no_sacan_de_mas_y_el_kardex_cuadra(): void
    {
        $usuario = User::factory()->create();
        $sucursal = $this->principal();
        $a = $this->producto('A');
        $b = $this->producto('B');

        try {
            foreach ([$a, $b] as $producto) {
                app(RegistrarMovimiento::class)->entrada($usuario, $sucursal, $producto, Cantidad::de(25), '1', 'Inicial');
            }

            // Cuatro procesos intentan 40 salidas con stock para 25, y con los productos en distinto orden.
            $resultados = Process::pool(function (Pool $pool) use ($usuario, $sucursal, $a, $b): void {
                foreach ([[$a, $b], [$b, $a], [$a, $b], [$b, $a]] as [$uno, $otro]) {
                    $pool->path(base_path())
                        ->env(['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName()])
                        ->command([PHP_BINARY, 'tests/Soporte/salidas_simultaneas.php', (string) $usuario->id, (string) $sucursal->id, (string) $uno->id, (string) $otro->id, '10']);
                }
            })->start()->wait();

            $hechas = 0;

            foreach (range(0, 3) as $indice) {
                $this->assertSame(0, $resultados[$indice]->exitCode(), $resultados[$indice]->output().$resultados[$indice]->errorOutput());
                $hechas += (int) $resultados[$indice]->output();
            }

            $this->assertSame(25, $hechas);

            foreach ([$a, $b] as $producto) {
                $this->assertSame('0.000', $this->existencia($producto, $sucursal)->cantidad);
                $this->assertSame(26, DB::table('movimientos_stock')->where('producto_id', $producto->id)->count());
            }

            $this->artisan('inventario:verificar')->assertSuccessful();
        } finally {
            DB::table('movimientos_stock')->whereIn('producto_id', [$a->id, $b->id])->delete();
            DB::table('existencias')->whereIn('producto_id', [$a->id, $b->id])->delete();
            DB::table('productos')->whereIn('id', [$a->id, $b->id])->delete();
            DB::table('users')->where('id', $usuario->id)->delete();
        }
    }
}
