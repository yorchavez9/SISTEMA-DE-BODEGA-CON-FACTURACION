<?php

namespace Tests\Feature\Facturacion;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Models\ApiLog;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Services\RepresentacionImpresa;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Models\Auditoria;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Http\Controllers\VentaController;
use App\Modules\Ventas\Mail\ComprobanteAlCliente;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class FacturacionTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    private ApiSunatFalsa $api;

    private Producto $producto;

    private User $admin;

    private Cliente $empresa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        Storage::fake('local');
        Empresa::principal()->update(['regimen' => Regimen::Mype, 'igv_tasa' => '18.00']);
        $this->admin = $this->usuarioConRol(RolBase::Administrador);
        $this->producto = $this->producto('Aceite'); // S/ 5.00
        app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $this->producto, Cantidad::de(100), '3', 'Inicial');
        app(CajaService::class)->abrir($this->admin, Caja::query()->firstOrFail(), Dinero::de(500));
        $this->empresa = Cliente::query()->create(['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'CLIENTE SA'])->refresh();
        $this->actingAs($this->admin);
        $this->api = ApiSunatFalsa::activar();
        ApiSunatFalsa::series($this->principal());
    }

    public function test_no_se_desconecta_con_comprobantes_sin_confirmar_y_su_historia_sigue_en_reportes(): void
    {
        $this->boleta();
        $comprobante = Comprobante::query()->firstOrFail();
        $ruta = '/configuracion/empresas/'.Empresa::principal()->id.'/facturacion/desconectar';

        $comprobante->forceFill(['estado' => EstadoComprobante::ErrorDatos, 'entorno' => Entorno::Produccion])->save();
        $this->post($ruta, ['confirmado' => true])->assertInertiaFlash('toast.type', 'error');
        $this->assertNotNull(ConexionFacturacion::deEmpresa(Empresa::principal()->id));

        // Con datos por corregir pero en pruebas no impide: no vale ante SUNAT.
        $comprobante->forceFill(['entorno' => Entorno::Beta])->save();
        $this->post($ruta, ['confirmado' => true])->assertInertiaFlash('toast.type', 'success');

        $this->assertNull(ConexionFacturacion::deEmpresa(Empresa::principal()->id));
        $this->assertSame(1, ConexionFacturacion::vigentes(DB::table('comprobantes'))->count());
    }

    public function test_en_pruebas_el_ruc_se_cambia_y_en_produccion_ya_no(): void
    {
        $this->boleta();
        $empresa = Empresa::principal();
        $datos = [
            'ruc' => '20131312955', 'razon_social' => 'OTRA EMPRESA SAC', 'nombre_comercial' => null, 'direccion' => 'Av. Lima 1', 'ubigeo' => '150101',
            'departamento' => 'LIMA', 'provincia' => 'LIMA', 'distrito' => 'LIMA', 'telefono' => null, 'email' => null,
        ];

        $this->get("/configuracion/empresas/{$empresa->id}")->assertInertia(fn ($pagina) => $pagina->where('empresa.emitio', true)->where('empresa.ruc_fijo', false));

        // Solo emitió en pruebas: el RUC cambia y la cuenta del anterior se desconecta.
        $this->put("/configuracion/empresas/{$empresa->id}", $datos)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $this->assertSame('20131312955', $empresa->refresh()->ruc);
        $this->assertNull(ConexionFacturacion::deEmpresa($empresa->id));
        $this->assertSame(1, Comprobante::query()->where('empresa_id', $empresa->id)->count());

        // Con algo emitido en producción, el RUC queda fijo.
        Comprobante::query()->update(['entorno' => Entorno::Produccion]);
        $this->get("/configuracion/empresas/{$empresa->id}")->assertInertia(fn ($pagina) => $pagina->where('empresa.ruc_fijo', true));
        $this->put("/configuracion/empresas/{$empresa->id}", [...$datos, 'ruc' => '20601234565'])->assertInertiaFlash('toast.type', 'error');
        $this->assertSame('20131312955', $empresa->refresh()->ruc);
    }

    public function test_una_boleta_aceptada_guarda_sus_archivos_y_numera_en_orden(): void
    {
        $this->boleta();
        $this->boleta();

        [$primera, $segunda] = Comprobante::query()->orderBy('id')->get()->all();
        $this->assertSame(['B001-00000001', 'B001-00000002'], [$primera->numero(), $segunda->numero()]);
        $this->estado('aceptado', $primera);
        $this->assertSame('10.00', $primera->total_api);
        Storage::disk('local')->assertExists(['comprobantes/empresa-'.Empresa::principal()->id.'/beta/2026/12/03-B001-1.xml', 'comprobantes/empresa-'.Empresa::principal()->id.'/beta/2026/12/03-B001-1.zip']);

        $solicitud = $this->api->documentos[101]['solicitud'];
        $this->assertSame(['tipo_doc' => '0', 'num_doc' => '99999999', 'razon_social' => 'CONSUMIDOR FINAL'], $solicitud['cliente']);
        $this->assertSame([8.47, 1.53, 5], [$solicitud['items'][0]['mto_valor_venta'], $solicitud['items'][0]['igv'], $solicitud['items'][0]['precio_unitario']]);
        $this->get("/ventas/{$primera->venta_id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/ventas/{$primera->venta_id}/ticket")->assertSee('Aceptada por SUNAT')->assertSee('no es el comprobante de pago');
    }

    public function test_el_pos_muestra_las_observaciones_de_sunat_y_entrega_sus_archivos(): void
    {
        $this->api->notas = ['4287 - El precio unitario no coincide con el valor de venta.'];
        $this->boleta();
        $venta = $this->ultimo()->venta_id;

        $this->getJson("/ventas/{$venta}/comprobante")->assertOk()->assertJson([
            'situacion' => 'observado', 'estado_nombre' => 'Aceptado con observaciones', 'tono' => 'aviso',
            'observaciones' => ['4287 - El precio unitario no coincide con el valor de venta.'],
            'pdf' => true, 'xml' => true, 'cdr' => true, 'sin_cdr' => null, 'consultable' => false, 'en_curso' => false,
        ]);
        $this->get("/ventas/{$venta}/archivos/xml")->assertOk()->assertDownload('03-B001-1.xml');
        $this->get("/ventas/{$venta}/archivos/cdr")->assertOk()->assertDownload('R-03-B001-1.zip');
        $pdf = $this->get("/ventas/{$venta}/pdf?formato=a4&descargar=1")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('a4', (string) $pdf->getContent());
        $this->postJson("/ventas/{$venta}/comprobante/consultar")->assertStatus(422);
    }

    public function test_la_boleta_del_resumen_sigue_pendiente_y_sin_cdr_propio(): void
    {
        $this->boleta('resumen');
        $venta = $this->ultimo()->venta_id;

        $this->getJson("/ventas/{$venta}/comprobante")->assertOk()->assertJson([
            'situacion' => 'resumen', 'estado_nombre' => 'Pendiente de resumen diario',
            'pdf' => true, 'xml' => true, 'cdr' => false, 'consultable' => false, 'en_curso' => false,
        ])->assertJsonPath('sin_cdr', fn (string $motivo) => str_contains($motivo, 'resumen'));
        $this->getJson("/ventas/{$venta}/archivos/cdr")->assertStatus(422);
        $this->postJson("/ventas/{$venta}/comprobante/consultar")->assertStatus(422);
    }

    public function test_desde_el_pos_se_consulta_a_sunat_sin_esperar(): void
    {
        $this->api->alEnviar = 'enviado';
        $this->boleta();
        $venta = $this->ultimo()->venta_id;

        $this->getJson("/ventas/{$venta}/comprobante")->assertJson(['situacion' => 'procesando', 'en_curso' => true, 'consultable' => true, 'cdr' => false]);
        $this->getJson("/ventas/{$venta}/archivos/cdr")->assertStatus(422);

        $this->api->responderSunat(101, ['estado' => 'aceptado']);
        $this->postJson("/ventas/{$venta}/comprobante/consultar")->assertOk()->assertJson(['situacion' => 'aceptado', 'tono' => 'exito', 'cdr' => true]);
    }

    public function test_los_totales_coinciden_con_descuento_bolsa_exonerado_e_ivap(): void
    {
        $bolsa = $this->producto('Bolsa', datos: ['precio_venta' => '0.70', 'afecto_icbper' => true, 'es_servicio' => true]);
        $papa = $this->producto('Papa', 'KGM', ['precio_venta' => '3.33', 'tip_afe_igv' => AfectacionIgv::Exonerado, 'es_servicio' => true]);
        $arroz = $this->producto('Arroz', datos: ['precio_venta' => '4.19', 'tip_afe_igv' => AfectacionIgv::Ivap, 'es_servicio' => true]);

        $mezcla = ['tipo_documento' => '03', 'modo_envio' => 'individual', 'total' => '24.97', 'lineas' => [
            $this->linea($this->producto, '3', '0.37'), $this->linea($bolsa, '3'), $this->linea($papa, '1.255'), $this->linea($arroz, '1', '0.13'),
        ], 'pagos' => [$this->pago('50')]];

        // SUNAT rechaza (2644) el IVAP junto a otros productos: se avisa antes de cobrar.
        $this->assertStringContainsString('arroz pilado (IVAP) en un comprobante aparte', $this->vender($mezcla, 422));
        $this->assertDatabaseCount('ventas', 0);

        $this->vender([...$mezcla, 'total' => '20.91', 'lineas' => array_slice($mezcla['lineas'], 0, 3)]);
        $this->travel(11)->seconds();
        $this->vender([...$mezcla, 'total' => '4.06', 'lineas' => [$this->linea($arroz, '1', '0.13')]]);

        foreach ([101, 102] as $id) {
            $comprobante = Comprobante::query()->where('api_id', $id)->firstOrFail();
            $this->assertSame([$comprobante->total, 'aceptado', false], [$comprobante->total_api, $comprobante->estado->value, $comprobante->totalDistinto()]);
        }

        $items = $this->api->documentos[101]['solicitud']['items'];
        $this->assertSame([1.5, 0.5], [$items[1]['icbper'], $items[1]['factor_icbper']]);
        $this->assertSame(['10', '10', '20'], array_column($items, 'tip_afe_igv'));
        $this->assertSame(['17'], array_column($this->api->documentos[102]['solicitud']['items'], 'tip_afe_igv'));

        // La nota de venta no va a SUNAT: ahí sí se pueden juntar.
        $this->travel(11)->seconds();
        $this->vender([...$mezcla, 'tipo_documento' => '00', 'modo_envio' => null]);
    }

    public function test_el_registro_de_ventas_desglosa_cada_comprobante(): void
    {
        $papa = $this->producto('Papa', 'KGM', ['precio_venta' => '3.33', 'tip_afe_igv' => AfectacionIgv::Exonerado, 'es_servicio' => true]);
        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'total' => '14.97', 'lineas' => [$this->linea($this->producto, '3', '0.03')]]);
        $this->devolver('1');
        $this->vender(['tipo_documento' => '01', 'cliente_id' => $this->empresa->id, 'total' => '13.33', 'lineas' => [$this->linea($this->producto, '2'), $this->linea($papa, '1')]]);

        $filas = $this->get('/reportes/comprobantes?agrupar=registro&desde=2026-12-21&hasta=2026-12-21')->assertOk()
            ->viewData('page')['props']['reporte'];
        $porNumero = array_column($filas['filas'], null, 'numero');

        $this->assertSame(['03', '14.97', '0.00'], [$porNumero['B001-1']['tipo'], $porNumero['B001-1']['total'], $porNumero['B001-1']['exonerada']]);
        $this->assertSame(['-4.99', '03 B001-1'], [$porNumero['BC01-1']['total'], $porNumero['BC01-1']['referencia']]);
        $factura = $porNumero['F001-1'];
        $this->assertSame(['20100070970', '8.47', '1.53', '3.33', '13.33'], [$factura['doc_numero'], $factura['gravada'], $factura['igv'], $factura['exonerada'], $factura['total']]);
        $this->assertSame('23.31', $filas['totales']->total);
        foreach ($filas['filas'] as $fila) {
            $this->assertSame($fila['total'], number_format((float) $fila['gravada'] + (float) $fila['igv'] + (float) $fila['exonerada'], 2, '.', ''), $fila['numero']);
        }
    }

    public function test_en_nuevo_rus_todo_va_inafecto(): void
    {
        Empresa::principal()->update(['regimen' => Regimen::NuevoRus, 'igv_tasa' => '0.00']);
        $this->boleta();

        $item = $this->api->documentos[101]['solicitud']['items'][0];
        $this->assertSame(['30', 0, 10], [$item['tip_afe_igv'], $item['igv'], $item['mto_valor_venta']]);
    }

    public function test_un_fiado_con_factura_declara_la_cuota(): void
    {
        $this->empresa->update(['limite_credito' => '100']);
        $datos = ['tipo_documento' => '01', 'cliente_id' => $this->empresa->id, 'credito' => true, 'pagos' => [$this->pago('4')]];

        $this->assertStringContainsString('desde mañana', $this->vender([...$datos, 'vence_el' => '2026-12-21'], 422));
        $this->vender([...$datos, 'vence_el' => '2027-01-10']);

        $solicitud = $this->api->documentos[101]['solicitud'];
        $this->assertSame(['Credito', [['monto' => 6, 'fecha_pago' => '2027-01-10']]], [$solicitud['forma_pago'], $solicitud['cuotas']]);
        $this->assertSame('20100070970', $solicitud['cliente']['num_doc']);
    }

    public function test_la_factura_de_un_bien_sujeto_lleva_la_detraccion(): void
    {
        $azucar = $this->producto('Azúcar rubia', 'KGM', ['precio_venta' => '4.00', 'detraccion_codigo' => '001', 'detraccion_porcentaje' => '10']);
        $leche = $this->producto('Leche fresca', 'KGM', ['precio_venta' => '5.00', 'detraccion_codigo' => '023', 'detraccion_porcentaje' => '4']);

        foreach ([$azucar, $leche] as $producto) {
            app(RegistrarMovimiento::class)->entrada($this->admin, $this->principal(), $producto, Cantidad::de(1000), '3', 'Inicial');
        }

        $factura = ['tipo_documento' => '01', 'cliente_id' => $this->empresa->id, 'total' => '800', 'lineas' => [$this->linea($azucar, '200')], 'pagos' => [$this->pago('800')]];

        // Sin la cuenta del Banco de la Nación no sale.
        $this->assertStringContainsString('cuenta del Banco de la Nación', $this->vender($factura, 422));
        $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/detracciones', ['cuenta_detracciones' => '00-123'])->assertSessionHasErrors('cuenta_detracciones');
        $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/detracciones', ['cuenta_detracciones' => '00012345678'])->assertSessionHasNoErrors();

        $this->vender($factura);
        $this->assertSame(['cod_bien' => '001', 'porcentaje' => 10, 'monto' => 80, 'cta_banco' => '00012345678'], $this->api->documentos[101]['solicitud']['detraccion']);
        $this->assertSame('80.00', Venta::query()->latest('id')->firstOrFail()->detraccion['monto'] ?? null);

        // Con boleta, o de S/ 700 para abajo, no corresponde.
        $this->vender([...$factura, 'tipo_documento' => '03', 'modo_envio' => 'individual']);
        $this->vender([...$factura, 'total' => '700', 'lineas' => [$this->linea($azucar, '175')], 'pagos' => [$this->pago('700')]]);
        $this->assertArrayNotHasKey('detraccion', $this->api->documentos[102]['solicitud']);
        $this->assertArrayNotHasKey('detraccion', $this->api->documentos[103]['solicitud']);

        // Una factura declara un solo bien sujeto.
        $mezcla = [...$factura, 'total' => '805', 'lineas' => [$this->linea($azucar, '200'), $this->linea($leche, '1')], 'pagos' => [$this->pago('805')]];
        $this->assertStringContainsString('distinta detracción', $this->vender($mezcla, 422));

        // Al fiar, la cuota no incluye lo que el cliente deposita en el Banco de la Nación.
        $this->empresa->update(['limite_credito' => '1000']);
        $this->vender([...$factura, 'credito' => true, 'vence_el' => '2027-01-10', 'pagos' => []]);
        $this->assertSame([['monto' => 720, 'fecha_pago' => '2027-01-10']], $this->api->documentos[104]['solicitud']['cuotas']);
    }

    public function test_un_timeout_no_duplica_tanto_si_llego_como_si_no(): void
    {
        $this->api->fallas = ['timeout_despues'];
        $this->boleta();
        $this->estado('incierto');

        $this->api->fallas = [];
        $this->avanzar(1);
        $this->estado('aceptado');
        $this->assertCount(1, $this->api->documentos);

        $this->api->fallas = ['timeout_antes', '503'];
        $this->boleta();
        $this->avanzar(1);
        $this->estado('incierto');
        $this->avanzar(5);
        $this->estado('aceptado');
        $this->assertSame([1, 2], array_column($this->api->documentos, 'correlativo'));
    }

    public function test_diez_ventas_con_la_api_caida_salen_despues_sin_duplicados(): void
    {
        // La mitad llegó a la API aunque aquí no se supo; la otra mitad, no.
        $this->api->fallas = [...array_fill(0, 5, 'timeout_despues'), ...array_fill(0, 5, 'timeout_antes')];

        foreach (range(1, 10) as $venta) {
            $this->boleta();
        }

        $this->assertDatabaseCount('ventas', 10);
        $this->assertSame(0, Comprobante::query()->where('estado', 'aceptado')->count());

        foreach ([1, 2, 5, 10] as $minutos) {
            $this->avanzar($minutos);
        }

        $this->assertSame(10, Comprobante::query()->where('estado', 'aceptado')->count());
        $numeros = array_column($this->api->documentos, 'correlativo');
        sort($numeros);
        $this->assertSame(range(1, 10), $numeros);
    }

    public function test_la_bandeja_busca_por_numero_venta_y_cliente(): void
    {
        $cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'ROSA DIAZ']);
        $this->boleta();
        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'cliente_id' => $cliente->id]);
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $encuentra = fn (string $texto, int $cantidad) => $this->get('/comprobantes?buscar='.$texto)
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('comprobantes.data', $cantidad));

        foreach (['B001-2' => 1, 'b001-00000002' => 1, 'B001' => 2, 'B001-9' => 0, '2' => 1, 'rosa' => 1, '45678912' => 1, '45678913' => 0] as $texto => $cantidad) {
            $encuentra((string) $texto, $cantidad);
        }
    }

    public function test_un_proceso_interrumpido_se_retoma_consultando(): void
    {
        $this->boleta();
        $comprobante = $this->ultimo();
        // Se cortó la luz después de que la API lo recibió y antes de guardar la respuesta.
        $comprobante->update(['estado' => 'emitiendo', 'api_id' => null, 'proximo_intento_at' => now()->addMinutes(5)]);

        $this->avanzar(1);
        $this->estado('emitiendo');
        $this->avanzar(5);
        $this->estado('aceptado');
        $this->assertCount(1, $this->api->documentos);
    }

    public function test_un_numero_ocupado_por_otro_documento_no_se_da_por_propio(): void
    {
        $this->boleta();
        Serie::query()->where('serie', 'B001')->update(['ultimo_correlativo' => 0]);
        Comprobante::query()->first()?->forceFill(['correlativo' => 99])->save();

        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'total' => '5', 'lineas' => [$this->linea($this->producto, '1')], 'pagos' => [$this->pago('5')]]);

        $this->estado('error_datos');
        $this->assertStringContainsString('ya existe en la API con otros datos', (string) $this->ultimo()->mensaje);
        $this->assertNull($this->ultimo()->api_id);
    }

    public function test_un_estado_desconocido_nunca_se_da_por_aceptado(): void
    {
        $this->api->alEnviar = 'algo_nuevo';
        $this->boleta();

        $this->estado('pendiente');
        $this->assertNull($this->ultimo()->aceptado_at);
    }

    public function test_la_consulta_es_escalonada_y_pide_el_envio_si_sunat_no_responde(): void
    {
        $this->api->alEnviar = 'pendiente';
        $this->boleta();
        $envios = fn (): int => Http::recorded(fn (Request $peticion): bool => str_ends_with($peticion->url(), '/enviar'))->count();

        foreach ([10, 30, 120] as $segundos) {
            $this->travel($segundos)->seconds();
            $this->artisan('facturacion:procesar');
        }

        $this->assertSame(0, $envios());
        $this->avanzar(10);
        $this->assertSame(1, $envios());

        $this->api->responderSunat(101, ['estado' => 'aceptado']);
        $this->avanzar(60);
        $this->estado('aceptado');
    }

    public function test_datos_rechazados_se_corrigen_con_el_mismo_numero(): void
    {
        $this->api->fallas = ['422'];
        $this->vender(['tipo_documento' => '01', 'cliente_id' => $this->empresa->id]);
        $this->estado('error_datos');
        $this->avanzar(120);
        $this->assertCount(0, $this->api->documentos);

        $url = "/comprobantes/{$this->ultimo()->id}/reintentar";
        $this->post($url, ['tipo_doc' => '1', 'num_doc' => '12345678', 'razon_social' => 'X'])->assertSessionHasErrors('tipo_doc');
        $this->post($url, ['tipo_doc' => '6', 'num_doc' => '20131312955', 'razon_social' => 'SUNAT'])->assertInertiaFlash('toast.type', 'info');

        $this->estado('aceptado');
        $this->assertSame([1, '20131312955'], [$this->api->documentos[101]['correlativo'], $this->api->documentos[101]['cliente']['num_doc']]);
        $this->post($url, ['tipo_doc' => '6', 'num_doc' => '20131312955', 'razon_social' => 'SUNAT'])->assertInertiaFlash('toast.type', 'error');
    }

    public function test_un_rechazo_de_sunat_se_corrige_y_reenvia(): void
    {
        $this->api->alEnviar = 'rechazado';
        $this->vender(['tipo_documento' => '01', 'cliente_id' => $this->empresa->id]);
        $this->estado('rechazado');
        // La campana del header lo avisa como urgente, y deja de hacerlo al corregirlo.
        $this->getJson('/alertas')->assertJsonFragment(['clave' => 'comprobantes', 'nivel' => 'critica', 'titulo' => '1 comprobante con problemas', 'href' => '/comprobantes?filtro=problemas']);

        $this->api->alEnviar = 'aceptado';
        $this->post("/comprobantes/{$this->ultimo()->id}/reintentar", ['tipo_doc' => '6', 'num_doc' => '20131312955', 'razon_social' => 'SUNAT']);
        $this->estado('enviado');
        $this->avanzar(1);
        $this->estado('aceptado');
        $this->assertSame('20131312955', $this->ultimo()->payload['cliente']['num_doc']);
    }

    public function test_sin_acceso_se_pausan_los_envios_y_siguen_al_verificar(): void
    {
        $this->api->fallas = ['401'];
        $this->boleta();
        $this->boleta();
        $this->assertSame(['por_emitir', 'por_emitir'], Comprobante::query()->pluck('estado')->map->value->all());
        $this->assertCount(1, Http::recorded(fn (Request $peticion): bool => $peticion->method() === 'POST'));
        $this->get('/comprobantes')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('avisos.pausa', 'La API de facturación rechazó las credenciales.'));

        ConexionFacturacion::deEmpresa(Empresa::principal()->id)?->forceFill(['pausada_at' => null])->save();
        $this->artisan('facturacion:procesar');
        $this->assertSame(2, Comprobante::query()->where('estado', 'aceptado')->count());
    }

    public function test_el_resumen_diario_sale_a_su_hora_y_acepta_todas_sus_boletas(): void
    {
        $this->boleta('resumen');
        $this->boleta('resumen');
        $this->estado('pendiente');
        $this->artisan('facturacion:procesar');
        $this->assertSame(0, ResumenDiario::query()->count());

        $this->travelTo('2026-12-21 23:00:00');
        $this->artisan('facturacion:procesar');
        $this->artisan('facturacion:procesar');
        $this->assertSame(1, ResumenDiario::query()->count());
        $this->estado('enviado');

        $this->api->resolver(901, 'aceptado');
        $this->avanzar(1);
        $this->assertSame(2, Comprobante::query()->where('estado', 'aceptado')->count());
        $this->assertSame('aceptado', ResumenDiario::query()->firstOrFail()->estado->value);
    }

    public function test_un_resumen_cuya_respuesta_se_perdio_no_se_repite(): void
    {
        $this->boleta('resumen');
        $this->api->fallas = ['timeout_despues'];
        $this->post('/comprobantes/resumen', ['fecha' => '2026-12-21'])->assertInertiaFlash('toast.type', 'info');
        $this->post('/comprobantes/resumen', ['fecha' => '2026-12-21'])->assertInertiaFlash('toast.type', 'error');

        $this->avanzar(1);
        $this->assertCount(1, $this->api->tramites);
        $this->estado('enviado');
        $this->api->resolver(901, 'rechazado', 'Error en el archivo');
        $this->avanzar(1);
        $this->estado('rechazado');
        $this->assertSame('Error en el archivo', $this->ultimo()->mensaje);
    }

    public function test_una_boleta_del_resumen_puede_enviarse_antes(): void
    {
        $this->boleta('resumen');
        $url = "/comprobantes/{$this->ultimo()->id}/enviar";
        $this->post($url)->assertInertiaFlash('toast.type', 'info');
        $this->post($url)->assertInertiaFlash('toast.type', 'error');
        $this->avanzar(1);

        $this->estado('aceptado');
        $this->assertSame('individual', $this->ultimo()->modo_envio?->value);
        $this->post('/comprobantes/resumen', ['fecha' => '2026-12-21'])->assertInertiaFlash('toast.type', 'error');
    }

    public function test_devolver_todo_anula_la_factura_con_una_baja(): void
    {
        $this->vender(['tipo_documento' => '01', 'cliente_id' => $this->empresa->id]);
        $this->devolver('2');
        $this->estado('anulando');

        $this->api->resolver(901, 'aceptado');
        $this->avanzar(1);
        $this->estado('anulado');
        $this->assertSame('anulacion', Devolucion::query()->firstOrFail()->tramite?->value);
        Http::assertSent(fn (Request $peticion): bool => str_ends_with($peticion->url(), '/anulaciones')
            && $peticion['fecha_generacion'] === '2026-12-21' && $peticion['detalles'][0]['correlativo'] === '1');
    }

    public function test_si_sunat_no_anula_la_boleta_se_ofrece_una_nota(): void
    {
        $this->boleta();
        $this->devolver('2');
        $this->api->resolver(901, 'rechazado', 'Fuera de plazo');
        $this->avanzar(1);
        $this->estado('aceptado');

        $this->get('/comprobantes')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('devoluciones.0.puede_emitir', true)->where('devoluciones.0.mensaje', 'Fuera de plazo'));
        $url = '/comprobantes/devoluciones/'.Devolucion::query()->firstOrFail()->id.'/nota';
        $this->post($url)->assertInertiaFlash('toast.type', 'info');
        $this->post($url)->assertInertiaFlash('toast.type', 'error');

        $nota = $this->ultimo();
        $this->assertSame(['BC01-00000001', 'aceptado', '10.00'], [$nota->numero(), $nota->estado->value, $nota->total_api]);
        $this->assertSame(['06', '1'], [$nota->payload['cod_motivo'], $nota->payload['doc_afectado_correlativo']]);
    }

    public function test_devolver_por_partes_emite_notas_que_suman_exacto(): void
    {
        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'total' => '14.97', 'lineas' => [$this->linea($this->producto, '3', '0.03')]]);
        $this->devolver('1');
        $this->devolver('2');

        $notas = Comprobante::query()->whereNotNull('devolucion_id')->get();
        $this->assertSame(['07', '07'], $notas->map(fn (Comprobante $nota) => $nota->payload['cod_motivo'])->all());
        $this->assertSame(['4.99', '9.98'], $notas->pluck('total_api')->all());
        $base = array_sum($notas->map(fn (Comprobante $nota) => $nota->payload['items'][0]['mto_valor_venta'])->all());
        $this->assertSame(Venta::query()->firstOrFail()->subtotal, number_format($base, 2));
    }

    public function test_fuera_de_plazo_o_sin_serie_la_devolucion_espera_o_usa_nota(): void
    {
        $this->boleta();
        $this->travel(8)->days();
        Serie::query()->where('serie', 'BC01')->update(['activa' => false]);
        $this->devolver('2');

        $this->assertStringContainsString('Falta una serie', (string) Devolucion::query()->firstOrFail()->tramite_mensaje);
        Serie::query()->where('serie', 'BC01')->update(['activa' => true]);
        $this->artisan('facturacion:procesar');
        $this->assertSame('06', $this->ultimo()->payload['cod_motivo']);
        $this->assertCount(0, $this->api->tramites);
    }

    public function test_una_devolucion_espera_a_que_sunat_acepte_la_venta(): void
    {
        $this->api->alEnviar = 'enviado';
        $this->boleta();
        $this->devolver('2');
        $this->assertCount(0, $this->api->tramites);

        $this->api->responderSunat(101, ['estado' => 'aceptado']);
        $this->avanzar(1);
        $this->assertCount(1, $this->api->tramites);
        $this->estado('anulando');
    }

    public function test_sin_serie_en_la_api_no_se_ofrece_ni_se_vende_con_boleta(): void
    {
        Serie::query()->where('serie', 'B001')->update(['sincronizada_at' => null]);
        $this->get('/vender')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('documentos', 2)->where('preferencias.documento', '00'));

        $this->assertStringContainsString('todavía no puede emitir', $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual'], 422));
        $this->assertDatabaseCount('ventas', 0);

        // Sin el régimen confirmado, la API podría aplicar otra tasa.
        Empresa::principal()->forceFill(['sincronizada_at' => null])->save();
        $this->get('/vender')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('documentos', 1));
        $this->assertSame('100.000', $this->existencia($this->producto, $this->principal())->cantidad);
    }

    public function test_no_se_guardan_credenciales_y_cada_quien_ve_lo_suyo(): void
    {
        $this->boleta();
        $registro = ApiLog::query()->get()->toJson();
        $this->assertStringNotContainsString('clave-privada', $registro);
        $this->assertStringNotContainsString('secreto-privado', $registro);

        $comprobante = $this->ultimo();
        $this->get("/comprobantes/{$comprobante->id}/archivos/xml")->assertOk()->assertDownload('03-B001-1.xml');
        $this->get("/comprobantes/{$comprobante->id}/archivos/env")->assertNotFound();

        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->get('/comprobantes')->assertForbidden();
        $this->get("/comprobantes/{$comprobante->id}/archivos/xml")->assertForbidden();
        $this->get("/ventas/{$comprobante->venta_id}/pdf")->assertForbidden();
    }

    public function test_no_se_cambia_lo_que_afecta_a_comprobantes_sin_enviar(): void
    {
        $this->api->fallas = ['422'];
        $this->boleta();
        $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/tributacion', ['regimen' => 'general', 'igv_tasa' => '10.50', 'confirmado' => true])->assertInertiaFlash('toast.type', 'error');
        $this->assertSame('18.00', Empresa::principal()->igv_tasa);

        $serie = Serie::query()->where('serie', 'B001')->firstOrFail();
        $datos = ['sucursal_id' => $serie->sucursal_id, 'tipo_comprobante' => '03', 'serie' => 'B001', 'ultimo_correlativo' => 1, 'entorno' => 'beta', 'activa' => false];
        $this->put("/configuracion/series/{$serie->id}", [...$datos, 'serie' => 'B009'])->assertInertiaFlash('toast.type', 'error');
        $this->put("/configuracion/series/{$serie->id}", [...$datos, 'ultimo_correlativo' => 0])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame([false, 1], [$serie->refresh()->activa, $serie->ultimo_correlativo]);
    }

    public function test_las_series_se_registran_en_la_sucursal_correcta(): void
    {
        $sucursal = $this->sucursal();
        ApiSunatFalsa::series($sucursal, '02');
        Serie::query()->update(['sincronizada_at' => null, 'activa' => false]);
        Serie::query()->whereIn('serie', ['B001', 'B002'])->update(['activa' => true]);
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        $creados = [];
        Http::fake(function (Request $peticion) use (&$creados) {
            if ($peticion->method() === 'POST') {
                $creados[] = $peticion->data();

                return Http::response(['estado' => 'exito', 'datos' => ['id' => 8, 'cod_local' => '0001']], 201);
            }

            return Http::response(['estado' => 'exito', 'datos' => str_ends_with($peticion->url(), '/sucursales')
                ? [['id' => 7, 'cod_local' => '0000']]
                : [['tipo_documento' => '03', 'serie' => 'B001', 'correlativo' => 0, 'sucursal' => ['cod_local' => '0000']]]]);
        });

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series/sincronizar')->assertInertiaFlash('toast.message', 'Completa la dirección y el ubigeo de Norte antes de enviar sus series.');
        $sucursal->update(['direccion' => 'Av. Norte 1', 'ubigeo' => '150101']);
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series/sincronizar')->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(['0001', 8], [$creados[0]['cod_local'], $creados[1]['series'][0]['sucursal_id']]);
        $this->assertSame(2, Serie::query()->whereNotNull('sincronizada_at')->count());
    }

    public function test_trae_de_la_api_las_series_que_ya_tiene_sin_cambiar_nada_alli(): void
    {
        Serie::query()->delete();
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        $cambios = 0;
        Http::fake(function (Request $peticion) use (&$cambios) {
            $cambios += $peticion->method() === 'GET' ? 0 : 1;

            return Http::response(['estado' => 'exito', 'datos' => [
                ['id' => 1, 'tipo_documento' => '03', 'serie' => 'B001', 'correlativo' => 25, 'sucursal' => ['cod_local' => '0000'], 'activo' => true],
                ['id' => 2, 'tipo_documento' => '01', 'serie' => 'F001', 'correlativo' => 3, 'sucursal' => ['cod_local' => '0000'], 'activo' => true],
                ['id' => 3, 'tipo_documento' => '09', 'serie' => 'T001', 'correlativo' => 1, 'sucursal' => ['cod_local' => '0000'], 'activo' => true],
                ['id' => 4, 'tipo_documento' => '03', 'serie' => 'B009', 'correlativo' => 0, 'sucursal' => ['cod_local' => '0000'], 'activo' => false],
                ['id' => 5, 'tipo_documento' => '03', 'serie' => 'B005', 'correlativo' => 0, 'sucursal' => ['cod_local' => '0099'], 'activo' => true],
            ]]);
        });
        $url = '/configuracion/empresas/'.Empresa::principal()->id.'/series/importar';

        $this->post($url)->assertInertiaFlash('toast.type', 'warning')
            // La de guías (T001) también se trae: el sistema emite guías de remisión.
            ->assertInertiaFlash('toast.message', 'Se trajeron 3 series de la API: B001, F001, T001. La serie B005 es del local 0099 de la API, que no corresponde a ninguna sucursal de esta empresa.');
        $boleta = Serie::query()->where('serie', 'B001')->firstOrFail();
        $this->assertSame([25, $this->principal()->id, true], [$boleta->ultimo_correlativo, $boleta->sucursal_id, $boleta->sincronizada_at !== null]);
        $this->assertSame(['B001', 'F001', 'T001'], Serie::query()->orderBy('serie')->pluck('serie')->all());

        $this->post($url)->assertInertiaFlash('toast.message', 'No había series nuevas en la API para este entorno. La serie B005 es del local 0099 de la API, que no corresponde a ninguna sucursal de esta empresa.');
        $this->assertSame(3, Serie::query()->count());
        $this->assertSame(0, $cambios);
    }

    public function test_cada_empresa_emite_con_su_ruc_su_cuenta_y_su_propia_numeracion(): void
    {
        $otra = Empresa::query()->create([
            'ruc' => '20601234565', 'razon_social' => 'OTRA SAC', 'direccion' => 'Av. 2', 'ubigeo' => '150101',
            'regimen' => Regimen::NuevoRus, 'nrus_categoria' => 1, 'igv_tasa' => '0.00',
        ]);
        $otra->forceFill(['sincronizada_at' => now()])->save();
        (new ConexionFacturacion)->forceFill([
            'empresa_id' => $otra->id, 'base_url' => 'https://93.184.216.34/api/v1', 'api_key' => 'clave-de-otra', 'api_secret' => 'secreto-de-otra',
            'entorno' => 'beta', 'verificada_at' => now(),
        ])->save();
        $tienda = $otra->sucursales()->create(['nombre' => 'Tienda Otra', 'cod_local' => '0000', 'direccion' => 'Av. 2', 'ubigeo' => '150101']);
        ApiSunatFalsa::series($tienda);
        $cajero = $this->usuarioConRol(RolBase::Administrador);
        app(RegistrarMovimiento::class)->entrada($cajero, $tienda, $this->producto, Cantidad::de(10), '3', 'Inicial');
        app(CajaService::class)->abrir($cajero, Caja::query()->where('sucursal_id', $tienda->id)->firstOrFail(), Dinero::de(100));

        $this->boleta();
        $this->actingAs($cajero)->put('/sucursal-activa', ['sucursal' => $tienda->id]);
        // En el Nuevo RUS de la otra empresa no hay facturas, aunque la principal sí las emita.
        $this->vender(['sucursal_id' => $tienda->id, 'tipo_documento' => '01', 'cliente_id' => $this->empresa->id], 422);
        $this->vender(['sucursal_id' => $tienda->id, 'tipo_documento' => '03', 'modo_envio' => 'individual']);

        $propia = $this->ultimo();
        $this->assertSame([$otra->id, 'B001-00000001', 'aceptado'], [$propia->empresa_id, $propia->numero(), $propia->refresh()->estado->value]);
        $this->assertSame('B001-00000001', Comprobante::query()->where('empresa_id', Empresa::principal()->id)->firstOrFail()->numero());
        $this->assertSame(['0.00', '0.00'], [$propia->venta->igv_tasa, $propia->venta->impuestos]);
        Http::assertSent(fn (Request $peticion) => str_ends_with($peticion->url(), '/boletas') && $peticion->method() === 'POST'
            && $peticion->header('X-Api-Key') === ['clave-de-otra'] && $peticion['serie'] === 'B001');
    }

    public function test_el_cliente_recibe_un_enlace_firmado_que_vence_y_deja_de_servir_si_se_anula(): void
    {
        $cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa', 'telefono' => '987 654 321']);
        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'cliente_id' => $cliente->id]);
        $comprobante = $this->ultimo();
        $this->boleta();
        $otro = $this->ultimo();

        $datos = $this->getJson("/ventas/{$comprobante->venta_id}/envio")->assertOk()
            ->assertJson(['celular' => '51987654321', 'correo' => null, 'cliente' => 'Rosa', 'correo_disponible' => false])
            ->json();
        $this->assertStringContainsString('Rosa', $datos['mensaje']);
        $this->assertStringContainsString('B001-00000001', $datos['mensaje']);

        // Sin sesión: abre con la firma, nunca sin ella ni con una alterada.
        auth()->logout();
        $this->get($datos['enlace'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/cpe/{$comprobante->id}")->assertForbidden();
        // La firma de uno no abre otro.
        $this->get(str_replace("/cpe/{$comprobante->id}", "/cpe/{$otro->id}", $datos['enlace']))->assertForbidden();

        $this->travel(VentaController::DIAS_ENLACE + 1)->days();
        $this->get($datos['enlace'])->assertForbidden();
        $this->travelBack();

        $comprobante->forceFill(['estado' => EstadoComprobante::Anulado])->save();
        $this->get($datos['enlace'])->assertStatus(410);
        $this->actingAs($this->admin);
        $this->assertStringContainsString('rechazado o anulado', (string) $this->getJson("/ventas/{$comprobante->venta_id}/envio")->assertStatus(422)->json('message'));
    }

    public function test_solo_se_envia_lo_que_sunat_acepto_o_va_en_el_resumen(): void
    {
        $this->boleta();
        $comprobante = $this->ultimo();
        $comprobante->forceFill(['estado' => EstadoComprobante::Enviado])->save();

        $this->getJson("/ventas/{$comprobante->venta_id}/comprobante")->assertJson(['compartible' => false, 'sin_compartir' => 'Se podrá enviar cuando SUNAT lo acepte.']);
        $this->getJson("/ventas/{$comprobante->venta_id}/envio")->assertStatus(422);

        $this->boleta('resumen');
        $this->getJson('/ventas/'.$this->ultimo()->venta_id.'/comprobante')->assertJson(['compartible' => true, 'sin_compartir' => null]);
    }

    public function test_el_correo_va_por_la_cola_con_pdf_y_xml_y_queda_en_la_actividad(): void
    {
        $cliente = Cliente::query()->create(['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa']);
        $this->vender(['tipo_documento' => '03', 'modo_envio' => 'individual', 'cliente_id' => $cliente->id]);
        $comprobante = $this->ultimo();
        $ruta = "/ventas/{$comprobante->venta_id}/envio/correo";
        $datos = ['correo' => 'Rosa@Correo.pe', 'mensaje' => 'Gracias por tu compra.', 'guardar' => true];

        // Con el correo de pruebas nada llegaría: no se finge un envío.
        Mail::fake();
        $this->postJson($ruta, $datos)->assertStatus(422);
        Mail::assertNothingQueued();

        config(['mail.default' => 'smtp']);
        $this->postJson($ruta, [...$datos, 'correo' => 'no-es-correo'])->assertJsonValidationErrors('correo');
        $this->postJson($ruta, $datos)->assertOk()->assertJson(['mensaje' => 'Se enviará a rosa@correo.pe en unos segundos.']);

        Mail::assertQueued(ComprobanteAlCliente::class, function (ComprobanteAlCliente $correo) use ($comprobante): bool {
            $correo->assertHasAttachedData(app(RepresentacionImpresa::class)->contenido($comprobante, 'a4'), 'B001-00000001.pdf', ['mime' => 'application/pdf']);
            $correo->assertSeeInHtml('Gracias por tu compra.');

            return $correo->hasTo('rosa@correo.pe') && $correo->comprobante->is($comprobante) && count($correo->attachments()) === 2;
        });
        $this->assertSame('rosa@correo.pe', $cliente->refresh()->email);
        $this->assertTrue(Auditoria::query()->where('accion', AccionAuditada::ComprobanteAlCorreo)->where('entidad_id', $comprobante->id)->exists());

        // Un correo que el cliente ya tenía no se reemplaza.
        $this->postJson($ruta, [...$datos, 'correo' => 'otro@correo.pe'])->assertOk();
        $this->assertSame('rosa@correo.pe', $cliente->refresh()->email);
    }

    private function boleta(string $modo = 'individual'): void
    {
        $this->vender(['tipo_documento' => '03', 'modo_envio' => $modo]);
    }

    /** @param  array<string, mixed>  $cambios */
    private function vender(array $cambios, int $estado = 200): string
    {
        return (string) $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null, 'modo_envio' => null,
            'credito' => false, 'vence_el' => null, 'total' => '10', 'lineas' => [$this->linea($this->producto, '2')], 'pagos' => [$this->pago('20')], ...$cambios,
        ])->assertStatus($estado)->json('message');
    }

    /** @return array<string, mixed> */
    private function linea(Producto $producto, string $cantidad, string $descuento = '0'): array
    {
        return ['producto_id' => $producto->id, 'presentacion_id' => null, 'cantidad' => $cantidad, 'descuento' => $descuento];
    }

    /** @return array<string, mixed> */
    private function pago(string $monto): array
    {
        return ['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => $monto, 'referencia' => null];
    }

    private function devolver(string $cantidad): void
    {
        $venta = Venta::query()->firstOrFail();
        $this->post("/ventas/{$venta->id}/devolver", [
            'motivo' => 'Vencido', 'metodo_pago_id' => $this->pago('0')['metodo_pago_id'],
            'lineas' => [['detalle_id' => $venta->detalles()->firstOrFail()->id, 'cantidad' => $cantidad, 'reingresa' => true]],
        ])->assertInertiaFlash('toast.type', 'success');
    }

    private function avanzar(int $minutos): void
    {
        $this->travel($minutos)->minutes();
        $this->artisan('facturacion:procesar');
    }

    private function ultimo(): Comprobante
    {
        return Comprobante::query()->latest('id')->firstOrFail();
    }

    private function estado(string $esperado, ?Comprobante $comprobante = null): void
    {
        $actual = ($comprobante ?? $this->ultimo())->refresh();
        $this->assertSame($esperado, $actual->estado->value, (string) $actual->mensaje);
    }
}
