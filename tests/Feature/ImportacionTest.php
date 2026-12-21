<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Importacion\Services\HojaExcel;
use App\Modules\Importacion\Services\ImportadorProductos;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class ImportacionTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private const array PRODUCTOS = ['Código interno', 'Código de barras', 'Nombre *', 'Categoría', 'Marca', 'Unidad', 'IGV *', 'Precio de venta *', 'Stock', 'Costo por unidad', 'Stock mínimo'];

    private const array CLIENTES = ['Nombre', 'Documento', 'Tipo de documento', 'Límite de crédito', 'Deuda actual', 'Vence'];

    private User $admin;

    /** @var list<string> */
    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        // Primero se deshace la transacción: si algo falla después, no bloquea a las demás pruebas.
        parent::tearDown();

        // Windows no borra un archivo que se dejó de leer a la mitad hasta que termina el proceso.
        array_map(fn (string $ruta): bool => @unlink($ruta), $this->temporales);
    }

    public function test_carga_productos_con_stock_costo_y_categorias(): void
    {
        $filas = [
            self::PRODUCTOS,
            ['ace-01', '7750001, 0075', 'Aceite Primor 1 L', 'Abarrotes > Aceites', 'Primor', '', 'Gravado', 'S/ 8,50', 24, 6.2, 6],
            [],
            ['', 7750002, 'Azúcar rubia', 'abarrotes', '', 'kilogramo', 'exonerado', 4.5, 10.5, 0.1 + 0.2, ''],
            ['', '', 'Arroz pilado', '', '', 'KGM', 'IVAP (arroz pilado)', 5, '', '', ''],
        ];

        $this->revisar('productos', $filas)->assertOk()->assertJson([
            'cantidad' => 3,
            'total_errores' => 0,
            'resumen' => [['valor' => '3'], ['valor' => '2'], ['valor' => 'S/ 151.95']],
        ]);
        $this->assertDatabaseCount('productos', 0);

        $this->cargar('productos', $filas)->assertInertiaFlash('toast.type', 'success');

        $aceite = Producto::query()->where('codigo_interno', 'ACE-01')->firstOrFail();
        $this->assertSame(['8.50', 'Abarrotes › Aceites', 'Primor'], [$aceite->precio_venta, $aceite->categoria?->nombreCompleto(), $aceite->marca?->nombre]);
        $this->assertSame(['0075', '7750001'], CodigoBarras::query()->where('producto_id', $aceite->id)->orderBy('codigo')->pluck('codigo')->all());
        $existencia = $this->existencia($aceite, $this->principal());
        $this->assertSame(['24.000', '6.200000', '6.000'], [$existencia->cantidad, $existencia->costo_promedio, $existencia->stock_minimo]);

        $azucar = Producto::query()->where('nombre', 'Azúcar rubia')->firstOrFail();
        $this->assertSame(['10.500', '0.300000'], [$this->existencia($azucar, $this->principal())->cantidad, $this->existencia($azucar, $this->principal())->costo_promedio]);
        $this->assertSame($aceite->categoria?->parent_id, $azucar->categoria_id);
        $this->assertSame('17', Producto::query()->where('nombre', 'Arroz pilado')->firstOrFail()->tip_afe_igv->value);
        $this->artisan('inventario:verificar')->assertSuccessful();
        $this->assertDatabaseHas(Auditoria::class, ['accion' => 'datos.importados', 'user_id' => $this->admin->id]);

        // Subirlo otra vez no duplica el stock.
        $this->revisar('productos', $filas)->assertJson(['cantidad' => 0]);
        $this->cargar('productos', $filas)->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('productos', 3);
        $this->assertSame('24.000', $existencia->refresh()->cantidad);
    }

    public function test_senala_cada_error_con_su_fila_y_no_guarda_nada(): void
    {
        $this->producto('Leche', datos: ['codigo_interno' => 'LEC']);
        $filas = [
            ['Mi lista de productos'],
            self::PRODUCTOS,
            ['', '', 'Bueno', '', '', '', 'Gravado', 5, 1, 2, ''],
            ['', '', 'leche', '', '', '', 'Gravado', 5, '', '', ''],
            ['', 'LEC', 'Otro', '', '', '', 'Gravado', 5, '', '', ''],
            ['', '', 'BUENO', '', '', '', 'Gravado', 5, '', '', ''],
            ['', '', 'Sin costo', '', '', '', 'Gravado', 5, 3, '', ''],
            ['', '', 'Medio', '', '', 'Unidad', 'Gravado', 5, 1.5, 2, ''],
            ['', '', 'Raro', '', '', 'Cajón', 'no sé', '1,250', -1, '', ''],
        ];

        $errores = collect($this->revisar('productos', $filas)->assertOk()->json('errores'))->groupBy('fila')->map->pluck('mensaje');
        $this->assertSame([4, 5, 6, 7, 8, 9], $errores->keys()->all());
        $this->assertStringContainsString('ya existe', $errores[4][0]);
        $this->assertStringContainsString('LEC ya pertenece', $errores[5][0]);
        $this->assertStringContainsString('fila 3', $errores[6][0]);
        $this->assertStringContainsString('costo por unidad', $errores[7][0]);
        $this->assertStringContainsString('stock', $errores[8][0]);
        $this->assertCount(4, $errores[9]);

        $this->cargar('productos', $filas)->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('productos', 1);
        $this->assertDatabaseCount('movimientos_stock', 0);
    }

    public function test_rechaza_archivos_que_no_sirven(): void
    {
        $this->revisar('productos', [['Hola', 'Mundo'], ['1', '2']])->assertJsonPath('message', 'No se encontraron los títulos de las columnas. Usa la plantilla.');
        $this->revisar('productos', [['Nombre', 'Stock'], ['Pan', 1]])->assertJsonPath('message', 'Faltan columnas en el archivo: IGV, Precio de venta.');
        $this->revisar('productos', [self::PRODUCTOS])->assertJsonPath('message', 'El archivo no tiene datos en la primera hoja.');
        $this->revisar('productos', [self::PRODUCTOS, ...array_fill(0, HojaExcel::FILAS_MAXIMAS + 1, ['', '', 'Pan'])])->assertUnprocessable();

        $falso = UploadedFile::fake()->createWithContent('lista.xlsx', 'no es un Excel');
        $this->postJson('/productos/importar/revisar', ['archivo' => $falso, 'sucursal_id' => $this->principal()->id])->assertUnprocessable();
        $csv = UploadedFile::fake()->createWithContent('lista.csv', 'Nombre');
        $this->postJson('/productos/importar/revisar', ['archivo' => $csv, 'sucursal_id' => $this->principal()->id])->assertJsonValidationErrorFor('archivo');

        // Con otra sucursal activa, el stock caería en el lugar equivocado.
        $this->postJson('/productos/importar/revisar', ['archivo' => $this->excel([self::PRODUCTOS]), 'sucursal_id' => $this->sucursal()->id])->assertUnprocessable();
    }

    public function test_la_plantilla_se_puede_llenar_y_leer(): void
    {
        foreach (['productos', 'clientes'] as $tipo) {
            $contenido = $this->get("/{$tipo}/importar/plantilla")->assertOk()->streamedContent();
            $archivo = UploadedFile::fake()->createWithContent('plantilla.xlsx', $contenido);
            $this->postJson("/{$tipo}/importar/revisar", ['archivo' => $archivo, 'sucursal_id' => $this->principal()->id])
                ->assertJsonPath('message', 'El archivo no tiene datos en la primera hoja.');
        }

        $columnas = app(ImportadorProductos::class)->columnas();
        $this->revisar('productos', [array_column($columnas, 'titulo'), array_column($columnas, 'ejemplo')])->assertJson(['cantidad' => 1, 'total_errores' => 0]);
    }

    public function test_carga_clientes_con_su_deuda_sin_contarla_como_venta(): void
    {
        $registrado = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa Quispe']);
        $filas = [
            self::CLIENTES,
            ['Rosa Quispe', 45678912, '', '', '20.50', new DateTimeImmutable('2027-01-31')],
            ['Luis Ramos', 1234567, '', 100, 45.5, '5/1/2027'],
            ['Vecina María', '', '', '', '', ''],
        ];

        $this->revisar('clientes', $filas)->assertJson(['cantidad' => 3, 'total_errores' => 0, 'total_avisos' => 2, 'resumen' => [['valor' => '2'], ['valor' => '2'], ['valor' => 'S/ 66.00']]]);
        $this->cargar('clientes', $filas)->assertInertiaFlash('toast.type', 'success');

        $luis = Cliente::query()->where('nombre', 'Luis Ramos')->firstOrFail();
        $this->assertSame(['01234567', '100.00'], [$luis->num_doc, $luis->limite_credito]);
        $deuda = Venta::query()->where('cliente_id', $luis->id)->firstOrFail();
        $this->assertSame(['45.50', '2027-01-05', "Deuda anterior N.º {$deuda->id}"], [$deuda->saldo, $deuda->vence_el?->toDateString(), $deuda->nombre()]);
        $this->assertDatabaseCount('movimientos_caja', 0);

        foreach (['vendedor', 'producto'] as $agrupar) {
            $this->get("/reportes/ventas?agrupar={$agrupar}")->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('reporte.totales.ventas', 0)->where('reporte.totales.total', '0.00')->etc());
        }

        $this->get('/fiados')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('resumen.deuda', '66.00')->etc());
        $this->get('/ventas')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('ventas.data.0.es_deuda_anterior', true)->etc());
        $this->get("/ventas/{$deuda->id}/ticket")->assertNotFound();
        $this->post("/ventas/{$deuda->id}/devolver", ['motivo' => 'x', 'lineas' => [['detalle_id' => 1, 'cantidad' => '1', 'reingresa' => true]]])->assertInertiaFlash('toast.type', 'error');

        // Volver a cargar no duplica la deuda.
        $this->cargar('clientes', $filas)->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(1, Venta::query()->where('cliente_id', $registrado->id)->count());
    }

    public function test_la_deuda_se_cobra_en_caja_y_solo_se_anula_sin_abonos(): void
    {
        $filas = [self::CLIENTES, ['Luis', '', '', '', 30, '']];
        $this->cargar('clientes', $filas);
        $deuda = Venta::query()->firstOrFail();
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(0));

        $this->post("/fiados/{$deuda->cliente_id}/abonos", ['monto' => '10', 'metodo_pago_id' => 1])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('20.00', $deuda->refresh()->saldo);
        $this->assertDatabaseHas('movimientos_caja', ['monto' => '10.00', 'tipo' => 'abono']);

        $this->post("/ventas/{$deuda->id}/anular-deuda")->assertInertiaFlash('toast.type', 'error');
        $this->post('/abonos/'.$deuda->abonos()->firstOrFail()->id.'/anular')->assertInertiaFlash('toast.type', 'success');
        $this->post("/ventas/{$deuda->id}/anular-deuda")->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['0.00', 'anulada'], [$deuda->refresh()->saldo, $deuda->estado()]);
        $this->post("/ventas/{$deuda->id}/anular-deuda")->assertInertiaFlash('toast.type', 'error');

        // Corregida, se puede volver a cargar.
        $this->cargar('clientes', $filas)->assertInertiaFlash('toast.type', 'success');
    }

    public function test_senala_errores_de_clientes(): void
    {
        $errores = $this->revisar('clientes', [
            self::CLIENTES,
            ['Ana', '12345', '', '', '', ''],
            ['Beto', '20123456789', 'RUC', '', '', ''],
            ['Carla', '', '', '', 5, '31/02/2027'],
            ['Dani', '', '', '', 5, ''],
            ['dani', '', '', '', 5, ''],
        ])->json('errores');

        $this->assertSame([2, 3, 4, 6], array_column($errores, 'fila'));
    }

    public function test_exige_los_mismos_permisos_que_las_pantallas(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));

        $this->get('/productos/importar/plantilla')->assertForbidden();
        $this->revisar('productos', [self::PRODUCTOS])->assertForbidden();
        $this->cargar('productos', [self::PRODUCTOS])->assertForbidden();
        $this->revisar('clientes', [self::CLIENTES, ['Ana', '', '', '', 50, '']])->assertJsonPath('errores.0.fila', 2);
        $this->revisar('clientes', [self::CLIENTES, ['Ana', '', '', '', '', '']])->assertJson(['cantidad' => 1]);
    }

    /** @param  list<list<mixed>>  $filas */
    private function revisar(string $tipo, array $filas): TestResponse
    {
        return $this->postJson("/{$tipo}/importar/revisar", ['archivo' => $this->excel($filas), 'sucursal_id' => $this->principal()->id]);
    }

    /** @param  list<list<mixed>>  $filas */
    private function cargar(string $tipo, array $filas): TestResponse
    {
        return $this->post("/{$tipo}/importar", ['archivo' => $this->excel($filas), 'sucursal_id' => $this->principal()->id]);
    }

    /** @param  list<list<mixed>>  $filas */
    private function excel(array $filas): UploadedFile
    {
        $ruta = (string) tempnam(sys_get_temp_dir(), 'excel');
        $this->temporales[] = $ruta;
        $libro = new Writer;
        $libro->openToFile($ruta);
        $libro->addRows(array_map(fn (array $fila): Row => new Row(array_map(fn (mixed $valor): Cell => Cell::fromValue($valor, $valor instanceof DateTimeImmutable ? (new Style)->withFormat('dd/mm/yyyy') : null), $fila)), $filas));
        $libro->close();

        return new UploadedFile($ruta, 'lista.xlsx', test: true);
    }
}
