<?php

namespace Tests\Feature\Reportes;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Compras\Models\Compra;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Reportes\Enums\TipoReporte;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Terceros\Models\Proveedor;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private const string DOS_DIAS = 'desde=2026-11-20&hasta=2026-11-21';

    private User $admin;

    private User $cajero;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        Empresa::principal()->update(['regimen' => Regimen::Mype]);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->producto = $this->producto('=Aceite', datos: ['categoria_id' => Categoria::query()->create(['nombre' => 'Abarrotes', 'activo' => true])->id]);
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->producto, Cantidad::de(30), '3', 'Inicial');
        app(CajaService::class)->abrir($this->cajero, Caja::query()->firstOrFail(), Dinero::de(50));
    }

    public function test_las_ventas_coinciden_con_la_caja_y_el_kardex(): void
    {
        $this->dosDias();

        $ventas = $this->reporte('ventas', self::DOS_DIAS.'&agrupar=dia');
        $this->assertSame([
            ['grupo' => '2026-11-20', 'ventas' => 2, 'vendido' => '19.00', 'devuelto' => '0.00', 'total' => '19.00', 'base' => '16.10', 'costo' => '12.00', 'utilidad' => '4.10', 'margen' => '25.5'],
            // Lo que no volvió al stock sigue costando: solo se descuentan 3 de los 6 soles.
            ['grupo' => '2026-11-21', 'ventas' => 1, 'vendido' => '5.00', 'devuelto' => '10.00', 'total' => '-5.00', 'base' => '-4.23', 'costo' => '0.00', 'utilidad' => '-4.23', 'margen' => null],
        ], $ventas['filas']);
        $totales = $ventas['totales'];
        $this->assertSame(['14.00', '12.00', '-0.13'], [$totales['total'], $totales['costo'], $totales['utilidad']]);

        $this->assertSame($totales['total'], Dinero::de((string) Venta::query()->sum('total'))->restar(Dinero::de((string) DB::table('devoluciones')->sum('total')))->__toString());
        $this->assertSame($totales['costo'], (string) Dinero::redondear((string) DB::table('movimientos_stock')->whereIn('tipo', ['venta', 'devolucion'])->selectRaw('-SUM(cantidad * costo_unitario) AS costo')->value('costo')));

        // Todo se cobró en el momento, así que la caja recibió lo mismo.
        $caja = $this->reporte('caja', self::DOS_DIAS.'&agrupar=metodo')['totales'];
        $this->assertSame(['24.00', '10.00', '14.00'], [$caja['ingresos'], $caja['egresos'], $caja['neto']]);

        foreach (['mes', 'producto', 'categoria', 'usuario'] as $agrupar) {
            $this->assertSame($totales, $this->reporte('ventas', self::DOS_DIAS."&agrupar={$agrupar}")['totales']);
        }

        $this->assertSame('=Aceite', $this->reporte('ventas', self::DOS_DIAS.'&agrupar=producto')['filas'][0]['grupo']);
        $this->assertSame($this->cajero->name, $this->reporte('ventas', self::DOS_DIAS.'&agrupar=usuario')['filas'][0]['grupo']);
    }

    public function test_el_inventario_reconstruye_una_fecha_pasada(): void
    {
        $this->dosDias();

        $primero = $this->reporte('inventario', 'desde=2026-11-20&hasta=2026-11-20');
        $this->assertSame(['grupo' => '=Aceite', 'inicial' => '0.000', 'entradas' => '30.000', 'salidas' => '4.000', 'final' => '26.000', 'valor' => '78.00'], $primero['filas'][0]);
        $segundo = $this->reporte('inventario', 'desde=2026-11-21&hasta=2026-11-21');
        $this->assertSame(['26.000', '1.000', '1.000', '26.000'], array_values(array_slice($segundo['filas'][0], 1, 4)));
        $this->assertSame($this->existencia($this->producto, $this->principal())->cantidad, $segundo['filas'][0]['final']);

        $movimientos = array_column($this->reporte('inventario', self::DOS_DIAS.'&agrupar=movimiento')['filas'], null, 'grupo');
        $this->assertSame(['15.00', '3.00'], [$movimientos['Venta']['sale'], $movimientos['Devolución de cliente']['entra']]);
    }

    public function test_las_compras_no_cuentan_las_anuladas(): void
    {
        $proveedor = Proveedor::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'MAYORISTA SA']);
        $this->actingAs($this->admin);

        foreach (['1', '2'] as $numero) {
            $this->post('/compras', [
                'sucursal_id' => $this->principal()->id, 'proveedor_id' => $proveedor->id, 'tipo_comprobante' => '01', 'serie' => 'F001', 'numero' => $numero,
                'fecha' => '2026-11-20', 'condicion' => 'credito', 'vence_el' => '2026-12-20', 'igv_tasa' => '18.00', 'importes_con_igv' => true, 'credito_fiscal' => true,
                'lineas' => [['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => '10', 'importe' => '35.40']],
            ])->assertInertiaFlash('toast.type', 'success');
        }

        // El id no se fija: otras pruebas del mismo proceso ya usaron números.
        $repetida = Compra::query()->where('numero', '2')->value('id');
        $this->post("/compras/{$repetida}/anular", ['motivo' => 'Repetida'])->assertInertiaFlash('toast.type', 'success');

        $this->assertSame([['grupo' => 'MAYORISTA SA', 'compras' => 1, 'subtotal' => '30.00', 'impuestos' => '5.40', 'total' => '35.40', 'saldo' => '35.40']], $this->reporte('compras')['filas']);
        $this->assertSame([['grupo' => '=Aceite', 'compras' => 1, 'unidades' => '10.000', 'promedio' => '3.00', 'costo' => '30.00']], $this->reporte('compras', 'agrupar=producto')['filas']);
    }

    public function test_todos_los_reportes_abren_y_se_descargan(): void
    {
        $this->dosDias();
        $this->actingAs($this->admin);

        foreach (TipoReporte::cases() as $tipo) {
            foreach (array_keys($tipo->agrupaciones()) as $agrupar) {
                $filtros = self::DOS_DIAS."&agrupar={$agrupar}&sucursal=todas";
                $this->get("/reportes/{$tipo->value}?{$filtros}")->assertOk();
                $this->get("/reportes/{$tipo->value}/excel?{$filtros}")->assertOk()->assertDownload("{$tipo->value}-{$agrupar}_2026-11-20_2026-11-21.xlsx");
            }
        }
    }

    public function test_el_excel_lleva_los_mismos_datos_sin_formulas(): void
    {
        $this->dosDias();
        $contenido = $this->actingAs($this->admin)->get('/reportes/ventas/excel?agrupar=producto&'.self::DOS_DIAS)->streamedContent();
        $ruta = (string) tempnam(sys_get_temp_dir(), 'prueba');
        file_put_contents($ruta, $contenido);

        $libro = new Reader;
        $libro->open($ruta);
        $filas = [];

        foreach ($libro->getSheetIterator() as $pagina) {
            foreach ($pagina->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
            }
        }

        $libro->close();
        $hoja = (string) file_get_contents("zip://{$ruta}#xl/worksheets/sheet1.xml");
        unlink($ruta);

        $producto = array_values(array_filter($filas, fn (array $fila): bool => ($fila[0] ?? '') === '=Aceite'))[0];
        $this->assertEquals(['=Aceite', 3, 3, 24, 10, 14, 11.87, 12, -0.13], array_slice($producto, 0, 9));
        $this->assertStringContainsString('=Aceite', $hoja);
        $this->assertStringNotContainsString('<f', str_replace('<font', '', $hoja));
        $this->assertSame('Total', $filas[count($filas) - 1][0]);
    }

    public function test_respeta_permisos_y_sucursales(): void
    {
        $this->dosDias();
        $this->actingAs($this->cajero)->get('/reportes')->assertForbidden();
        $this->get('/reportes/ventas/excel')->assertForbidden();

        $this->cajero->givePermissionTo('reportes.ver');
        $norte = $this->sucursal();
        $this->get('/reportes?'.self::DOS_DIAS)->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->has('tipos', 4)->has('sucursales', 1)
            ->missing('reporte.filas.0.costo')->missing('reporte.totales.utilidad'));
        $this->get('/reportes/compras')->assertForbidden();
        $this->get('/reportes/inventario')->assertInertia(fn (AssertableInertia $pagina) => $pagina->missing('reporte.filas.0.valor'));
        // Una sucursal ajena no se puede pedir por la dirección.
        $this->get("/reportes?sucursal={$norte->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('filtros.sucursal', (string) $this->principal()->id));

        $this->assertSame('0.00', $this->reporte('ventas', self::DOS_DIAS."&sucursal={$norte->id}")['totales']['total']);
        $this->assertSame('14.00', $this->reporte('ventas', self::DOS_DIAS.'&sucursal=todas')['totales']['total']);
    }

    public function test_corrige_las_fechas_que_no_sirven(): void
    {
        $this->actingAs($this->admin);
        $fechas = fn (string $filtros, string $desde, string $hasta, bool $recortado = false) => $this->get("/reportes?{$filtros}")->assertInertia(
            fn (AssertableInertia $pagina) => $pagina->where('filtros.desde', $desde)->where('filtros.hasta', $hasta)->where('recortado', $recortado));

        $fechas('', '2026-11-01', '2026-11-20');
        $fechas('desde=ayer&hasta[]=x', '2026-11-01', '2026-11-20');
        $fechas('desde=2026-02-31&hasta=2026-11-10', '2026-11-01', '2026-11-10');
        $fechas('desde=2026-11-10&hasta=2026-11-05', '2026-11-05', '2026-11-10');
        $fechas('desde=2020-01-01&hasta=2026-11-20', '2025-11-20', '2026-11-20', true);
        $this->get('/reportes/otro')->assertNotFound();
    }

    public function test_el_inicio_muestra_a_cada_uno_lo_suyo(): void
    {
        $this->dosDias();
        DB::table('existencias')->update(['stock_minimo' => 26]);

        // Quien solo cobra ve lo que vendió él: en el mes, 19 del día 20 y 5 - 10 devueltos hoy.
        $this->actingAs($this->cajero)->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.filtros.periodo', 'mes')
            ->where('panel.ventas.propias', true)
            ->where('panel.ventas.total', '14.00')
            ->where('panel.ventas.pulso.hoy', '-5.00')
            ->where('panel.ventas.utilidad', null)
            ->where('panel.serie.compras', false)
            ->where('panel.documentos', null)
            ->where('panel.productos', null)
            ->where('panel.sunat', null)
            ->where('panel.comprobantes', null)
            ->where('panel.caja', null)
            ->has('panel.recientes', 3)
            ->has('panel.cajas', 1)
            ->where('panel.stock.cantidad', 1));

        $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas.propias', false)
            ->where('panel.ventas.total', '14.00')
            ->where('panel.ventas.cantidad', 3)
            ->where('panel.periodo', ['desde' => '2026-11-01', 'hasta' => '2026-11-21', 'escala' => 'dia'])
            ->has('panel.serie.puntos', 21)
            ->where('panel.serie.puntos.19', ['clave' => '2026-11-20', 'ventas' => '19.00', 'compras' => '0.00'])
            ->where('panel.productos', [['nombre' => '=Aceite', 'total' => '14.00']])
            ->where('panel.documentos.0', ['tipo' => '00', 'nombre' => 'Nota de venta', 'total' => '14.00', 'cantidad' => 3])
            ->where('panel.sunat.total', 0)
            ->where('panel.comprobantes', 0));

        // Hoy contra ayer: -5 frente a 19.
        $this->actingAs($this->admin)->get('/dashboard?periodo=hoy')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas.total', '-5.00')
            ->where('panel.ventas.anterior', '19.00')
            ->where('panel.ventas.variacion', '-126.3')
            ->where('panel.periodo.escala', 'hora')
            ->has('panel.serie.puntos', 24)
            ->where('panel.serie.compras', false)
            ->where('panel.caja', ['ingresos' => '5.00', 'egresos' => '10.00']));

        $this->actingAs($this->usuarioConRol(RolBase::Vendedor))->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas', null)->where('panel.serie', null)->where('panel.recientes', null)->where('panel.cajas', null));
    }

    public function test_los_filtros_del_inicio_se_aplican_y_no_se_pueden_forzar(): void
    {
        $this->dosDias();
        $otra = Sucursal::query()->create(['empresa_id' => Empresa::principal()->id, 'nombre' => 'Norte', 'cod_local' => '0002']);

        // Solo boletas: ninguna; un período inventado vuelve al mes.
        $this->actingAs($this->admin)->get('/dashboard?tipo=03&periodo=siglo')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.filtros.tipo', '03')
            ->where('panel.filtros.periodo', 'mes')
            ->where('panel.ventas.total', '0.00')
            ->where('panel.productos', []));

        $this->actingAs($this->admin)->get('/dashboard?periodo=personalizado&desde=2026-11-20&hasta=2026-11-20')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas.total', '19.00')
            ->where('panel.periodo.escala', 'hora'));

        // El cajero no tiene la otra sucursal: se queda en la suya.
        $this->actingAs($this->cajero)->get("/dashboard?sucursal={$otra->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.filtros.sucursal', (string) $this->principal()->id)
            ->where('panel.sucursales', [])
            ->where('panel.ventas.total', '14.00'));

        $this->actingAs($this->admin)->get("/dashboard?sucursal={$otra->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas.total', '0.00')
            ->has('panel.sucursales', 2));

        $this->actingAs($this->admin)->get('/dashboard?sucursal=todas')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('panel.ventas.total', '14.00')
            ->where('panel.rendimiento.0.total', '14.00'));
    }

    /** Día 20: ventas de S/ 10 y S/ 9. Día 21: se devuelve la primera (una unidad ya no sirve) y se vende S/ 5. */
    private function dosDias(): void
    {
        $this->vender('2', '10');
        $this->vender('2', '9', '1');
        $this->travelTo('2026-11-21 09:00:00');
        $venta = Venta::query()->orderBy('id')->firstOrFail();

        foreach ([false, true] as $reingresa) {
            $this->actingAs($this->admin)->post("/ventas/{$venta->id}/devolver", [
                'motivo' => 'Vencido', 'metodo_pago_id' => $this->efectivo(),
                'lineas' => [['detalle_id' => $venta->detalles()->firstOrFail()->id, 'cantidad' => '1', 'reingresa' => $reingresa]],
            ])->assertInertiaFlash('toast.type', 'success');
        }

        $this->vender('1', '5');
    }

    private function vender(string $cantidad, string $total, string $descuento = '0'): void
    {
        $this->actingAs($this->cajero)->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => $total,
            'lineas' => [['producto_id' => $this->producto->id, 'presentacion_id' => null, 'cantidad' => $cantidad, 'descuento' => $descuento]],
            'pagos' => [['metodo_pago_id' => $this->efectivo(), 'monto' => $total, 'referencia' => null]],
        ])->assertOk();
    }

    private function efectivo(): int
    {
        return (int) MetodoPago::query()->where('nombre', 'Efectivo')->value('id');
    }

    /** @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>} */
    private function reporte(string $tipo, string $filtros = ''): array
    {
        return $this->actingAs($this->admin)->get("/reportes/{$tipo}?{$filtros}")->assertOk()->inertiaProps('reporte');
    }
}
