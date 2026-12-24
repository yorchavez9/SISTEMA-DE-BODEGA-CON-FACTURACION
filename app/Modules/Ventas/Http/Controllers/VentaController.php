<?php

namespace App\Modules\Ventas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Actions\AtenderComprobante;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\EmisorElectronico;
use App\Modules\Facturacion\Services\RepresentacionImpresa;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Ventas\Actions\AnularDeudaAnterior;
use App\Modules\Ventas\Actions\DevolverVenta;
use App\Modules\Ventas\Actions\RegistrarVenta;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Http\Requests\RegistrarVentaRequest;
use App\Modules\Ventas\Mail\ComprobanteAlCliente;
use App\Modules\Ventas\Models\Abono;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Modules\Ventas\Models\VentaPago;
use App\Support\Cantidad;
use App\Support\Celular;
use App\Support\Dinero;
use App\Support\Orden;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ventas de la sucursal activa. Sin permiso para ver todas, solo las propias. */
class VentaController extends Controller
{
    /** Días que el enlace del comprobante sirve al cliente. */
    public const int DIAS_ENLACE = 90;

    private const array FILTROS = ['todas', 'fiadas', 'devueltas'];

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:200'],
            'filtro' => ['nullable', 'string'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $buscar = trim($filtros['buscar'] ?? '');
        $filtro = in_array($filtros['filtro'] ?? '', self::FILTROS, true) ? $filtros['filtro'] : 'todas';
        $fecha = $filtros['fecha'] ?? '';

        return Inertia::render('ventas/index', [
            'filtros' => ['buscar' => $buscar, 'filtro' => $filtro, 'fecha' => $fecha],
            'metodos' => MetodoPago::query()->where('activo', true)->orderBy('id')->get(['id', 'nombre']),
            'ventas' => Venta::query()
                ->with(['cliente', 'usuario', 'detalles.producto.unidad', 'pagos.metodo', 'abonos.metodo', 'abonos.usuario', 'devoluciones.metodo', 'devoluciones.usuario', 'comprobante', 'guias'])
                ->where('sucursal_id', $sucursal->id)
                ->when($request->user()->cannot(Permiso::VentasVerTodas->value), fn ($consulta) => $consulta->where('user_id', $request->user()->id))
                ->when($buscar !== '', fn ($consulta) => $consulta->where(fn ($grupo) => $grupo
                    ->whereHas('cliente', fn ($cliente) => $cliente->buscar($buscar))
                    ->when(ctype_digit($buscar), fn ($numero) => $numero->orWhere('id', $buscar))))
                ->when($fecha !== '', fn ($consulta) => $consulta->whereDate('created_at', $fecha))
                ->when($filtro === 'fiadas', fn ($consulta) => $consulta->where('saldo', '>', 0))
                ->when($filtro === 'devueltas', fn ($consulta) => $consulta->where('devuelto', '>', 0))
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['venta' => 'id', 'total' => 'total']))
                ->paginate(20)
                ->withQueryString()
                ->through($this->fila(...)),
        ]);
    }

    public function store(Request $request, RegistrarVenta $accion): JsonResponse
    {
        $uuid = $request->string('uuid')->lower()->toString();
        // Si la primera respuesta se perdió, reintentar muestra la misma venta aunque algo haya cambiado.
        $anterior = Str::isUuid($uuid) ? Venta::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first() : null;

        if ($anterior === null) {
            $formulario = app(RegistrarVentaRequest::class);
            $sucursal = $this->activa->exigir($request->user(), $formulario->integer('sucursal_id'));
            $venta = $accion->ejecutar($request->user(), $sucursal, $formulario->datos($sucursal));
        }

        $venta ??= $anterior;

        return response()->json([
            ...$venta->only(['id', 'total', 'redondeo', 'saldo']),
            'nombre' => $venta->nombre(),
            'documento' => $venta->tipo_documento->etiqueta(),
            'comprobante' => $this->comprobante($venta),
            'vuelto' => (string) Dinero::de((string) $venta->pagos()->sum('vuelto')),
            'repetida' => $anterior !== null,
        ]);
    }

    public function ticket(Request $request, Venta $venta): View
    {
        $this->exigirVisible($request, $venta);

        abort_if($venta->es_deuda_anterior, 404);

        return view('ventas.ticket', [
            'venta' => $venta->load(['cliente', 'usuario', 'sucursal', 'sesion.caja', 'detalles', 'pagos.metodo', 'comprobante']),
            'empresa' => $venta->sucursal->empresa,
            'impresion' => Configuracion::impresion(),
        ]);
    }

    /** El punto de venta lo consulta mientras espera la respuesta de SUNAT. */
    public function estado(Request $request, Venta $venta): JsonResponse
    {
        $this->exigirVisible($request, $venta);

        return response()->json($this->comprobante($venta));
    }

    /** El PDF de la API: en ticket, del ancho de la impresora, o en A4. */
    public function pdf(Request $request, Venta $venta, RepresentacionImpresa $pdf): HttpResponse
    {
        $this->exigirVisible($request, $venta);
        abort_if($venta->comprobante === null, 404);
        $formato = $request->query('formato') === 'a4' ? 'a4' : (Configuracion::impresion()['ancho_mm'] === 58 ? 'ticket-58' : 'ticket-80');

        return $pdf->respuesta($venta->comprobante, $formato, $request->boolean('descargar'));
    }

    /** XML firmado o CDR de SUNAT, tal como los entrega la API. */
    public function archivo(Request $request, Venta $venta, string $tipo, EmisorElectronico $emisor): StreamedResponse
    {
        $this->exigirVisible($request, $venta);
        $comprobante = $venta->comprobante;
        abort_if($comprobante === null, 404);

        if (! $comprobante->tieneArchivo($tipo === 'xml' ? 'xml' : 'cdr')) {
            throw new FallaDeFacturacion('Este archivo todavía no está disponible.');
        }

        $ruta = $emisor->archivo($comprobante, $tipo);

        return Storage::disk('local')->download($ruta, ($tipo === 'cdr' ? 'R-' : '').basename($ruta));
    }

    /**
     * Lo necesario para entregar el comprobante: un enlace firmado al PDF, que
     * vence, y los datos de contacto del cliente. Nada sale del sistema aquí.
     */
    public function envio(Request $request, Venta $venta): JsonResponse
    {
        $this->exigirVisible($request, $venta);
        $comprobante = $venta->comprobante;
        abort_if($comprobante === null, 404);

        if (($motivo = $comprobante->motivoParaNoCompartir()) !== null) {
            throw new FallaDeFacturacion($motivo);
        }

        $vence = now()->addDays(self::DIAS_ENLACE);
        $cliente = $venta->cliente;
        $empresa = Empresa::query()->findOrFail($comprobante->empresa_id)->nombre();

        return response()->json([
            'enlace' => URL::temporarySignedRoute('comprobantes.publico', $vence, ['comprobante' => $comprobante->id]),
            'vence' => $vence->format('d/m/Y'),
            'celular' => Celular::internacional($cliente?->telefono),
            'correo' => $cliente?->email,
            'cliente' => $cliente?->nombre,
            // Con el correo de pruebas (log) nada llegaría: no se ofrece.
            'correo_disponible' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'mensaje' => trim(($cliente?->nombre ? "Hola, {$cliente->nombre}. " : 'Hola. ')."Gracias por tu compra en {$empresa}. Te enviamos tu {$comprobante->nombre()} por S/ ".number_format((float) $comprobante->total, 2).'.'),
        ]);
    }

    /** Pone en la cola el correo con el PDF y el XML; queda en la actividad. */
    public function enviarCorreo(Request $request, Venta $venta, Auditor $auditor): JsonResponse
    {
        $this->exigirVisible($request, $venta);
        $comprobante = $venta->comprobante;
        abort_if($comprobante === null, 404);

        if (($motivo = $comprobante->motivoParaNoCompartir()) !== null) {
            throw new FallaDeFacturacion($motivo);
        }

        abort_if(in_array(config('mail.default'), ['log', 'array'], true), 422, 'El correo del sistema no está configurado.');

        $datos = $request->validate([
            'correo' => ['required', 'email:rfc', 'max:255'],
            'mensaje' => ['required', 'string', 'max:1000'],
            'guardar' => ['boolean'],
        ]);
        $correo = Str::lower($datos['correo']);

        Mail::to($correo)->queue(new ComprobanteAlCliente($comprobante, $datos['mensaje']));

        // Solo si el cliente aún no tenía correo: no se pisa uno que ya existe.
        if (($datos['guardar'] ?? false) && $venta->cliente !== null && blank($venta->cliente->email)) {
            $venta->cliente->update(['email' => $correo]);
        }

        $auditor->registrar(AccionAuditada::ComprobanteAlCorreo, $request->user(), $comprobante, $comprobante->nombre(), despues: ['correo' => $correo]);

        return response()->json(['mensaje' => "Se enviará a {$correo} en unos segundos."]);
    }

    /** Pide a la API el estado ante SUNAT sin esperar la siguiente consulta automática. */
    public function consultar(Request $request, Venta $venta, AtenderComprobante $accion): JsonResponse
    {
        $this->exigirVisible($request, $venta);
        abort_if($venta->comprobante === null, 404);

        if ($venta->comprobante->esperaResumen()) {
            throw new FallaDeFacturacion('Esta boleta va a SUNAT en el resumen diario: su estado llega con él.');
        }

        $accion->adelantar($venta->comprobante);

        return response()->json($this->comprobante($venta->refresh()));
    }

    public function devolver(Request $request, Venta $venta, DevolverVenta $accion): RedirectResponse
    {
        $this->exigirVisible($request, $venta);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'max:255'],
            'metodo_pago_id' => ['nullable', 'integer', Rule::exists('metodos_pago', 'id')->where('activo', true)],
            'lineas' => ['required', 'array', 'list'],
            'lineas.*.detalle_id' => ['required', 'integer'],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lineas.*.reingresa' => ['required', 'boolean'],
        ], ['lineas.required' => 'Indica qué productos se devuelven.']);

        $devolucion = $accion->ejecutar(
            $request->user(),
            $venta,
            array_values(array_map(fn (array $linea): array => [
                'detalle_id' => (int) $linea['detalle_id'],
                'cantidad' => Cantidad::de((string) $linea['cantidad']),
                'reingresa' => (bool) $linea['reingresa'],
            ], $datos['lineas'])),
            $datos['motivo'],
            $request->filled('metodo_pago_id') ? MetodoPago::query()->findOrFail($request->integer('metodo_pago_id')) : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => Dinero::de($devolucion->reembolso)->esCero()
            ? 'Devolución registrada. No hay dinero que entregar.'
            : "Devolución registrada. Entrega S/ {$devolucion->reembolso} al cliente."]);

        return back(fallback: route('ventas.index'));
    }

    public function anularDeuda(Request $request, Venta $venta, AnularDeudaAnterior $accion): RedirectResponse
    {
        $this->exigirVisible($request, $venta);
        $accion->ejecutar($request->user(), $venta);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deuda anulada.']);

        return back(fallback: route('ventas.index'));
    }

    /** @return array<string, mixed>|null */
    private function comprobante(Venta $venta): ?array
    {
        $comprobante = $venta->comprobante;

        if ($comprobante === null) {
            return null;
        }

        $situacion = $comprobante->situacion();
        $espera = $comprobante->esperaResumen();
        $resumen = $comprobante->modo_envio === ModoEnvioBoletas::Resumen;

        return [
            'nombre' => $comprobante->nombre(),
            // El ancho del ticket que entrega pdf(): el visor lo nombra tal cual.
            'ticket_mm' => Configuracion::impresion()['ancho_mm'],
            'numero' => $comprobante->numero(),
            'estado' => $comprobante->estado->value,
            'estado_nombre' => $situacion['etiqueta'],
            'situacion' => $situacion['clave'],
            'tono' => $situacion['tono'],
            // Lo que dijo SUNAT o la API; el de un aceptado sin observaciones no aporta.
            'mensaje' => $situacion['clave'] === 'aceptado' ? null : $comprobante->mensaje,
            'codigo' => $comprobante->codigo_sunat,
            'observaciones' => $comprobante->observacionesSunat(),
            'modo_envio' => $comprobante->modo_envio?->etiqueta(),
            'entorno' => $comprobante->entorno->etiqueta(),
            'pdf' => $comprobante->tienePdf(),
            'compartible' => $comprobante->compartible(),
            'sin_compartir' => $comprobante->motivoParaNoCompartir(),
            'xml' => $comprobante->tieneArchivo('xml'),
            'cdr' => $comprobante->tieneArchivo('cdr'),
            'sin_cdr' => match (true) {
                $comprobante->tieneArchivo('cdr') => null,
                $resumen => 'SUNAT responde a las boletas del resumen diario con un solo CDR, el del resumen. Está en Comprobantes.',
                $comprobante->estado === EstadoComprobante::Aceptado => 'La API todavía no entrega el CDR. Actualiza en unos segundos.',
                default => 'El CDR llega cuando SUNAT responde.',
            },
            'consultable' => ! $espera && in_array($comprobante->estado, [EstadoComprobante::PorEmitir, EstadoComprobante::Incierto, EstadoComprobante::Pendiente, EstadoComprobante::Enviado], true),
            'en_curso' => ! $espera && in_array($comprobante->estado, EstadoComprobante::enProceso(), true),
        ];
    }

    private function exigirVisible(Request $request, Venta $venta): void
    {
        $usuario = $request->user();

        abort_unless(
            $this->activa->exigir($usuario)->id === $venta->sucursal_id
                && ($venta->user_id === $usuario->id || $usuario->can(Permiso::VentasVerTodas->value)),
            403,
        );
    }

    /** @return array<string, mixed> */
    private function fila(Venta $venta): array
    {
        return [
            ...$venta->only(['id', 'subtotal', 'descuento', 'impuestos', 'icbper', 'total', 'redondeo', 'saldo', 'devuelto']),
            'nombre' => $venta->nombre(),
            'es_deuda_anterior' => $venta->es_deuda_anterior,
            'documento' => $venta->es_deuda_anterior ? 'Carga inicial' : $venta->tipo_documento->etiqueta(),
            'sin_emitir' => $venta->tipo_documento !== DocumentoVenta::Nota && $venta->comprobante === null,
            'comprobante' => $this->comprobante($venta),
            'modo_envio' => $venta->modo_envio?->etiqueta(),
            'cliente' => $venta->cliente?->nombre,
            // La última guía del reparto: una rechazada se reemplaza por otra.
            'guia' => $venta->relationLoaded('guias') ? $venta->guias->sortByDesc('id')->map(fn (GuiaRemision $guia): array => [
                'nombre' => $guia->nombre(),
                'estado' => $guia->estado->value,
                'estado_nombre' => $guia->estado->etiqueta(),
            ])->first() : null,
            'usuario' => $venta->usuario->name,
            'fecha' => $venta->created_at->toIso8601String(),
            'vence_el' => $venta->vence_el?->toDateString(),
            'detraccion' => $venta->detraccion,
            'estado' => $venta->estado(),
            'detalles' => $venta->detalles->map(fn (VentaDetalle $detalle): array => [
                ...$detalle->only(['id', 'descripcion', 'presentacion', 'cantidad', 'devuelta', 'precio_unitario', 'descuento', 'total']),
                'es_servicio' => $detalle->producto->es_servicio,
            ]),
            'pagos' => $venta->pagos->map(fn (VentaPago $pago): array => [
                ...$pago->only(['id', 'monto', 'vuelto', 'referencia']),
                'metodo' => $pago->metodo->nombre,
            ]),
            'abonos' => $venta->abonos->map(fn (Abono $abono): array => [
                ...$abono->only(['id', 'monto', 'referencia']),
                'metodo' => $abono->metodo->nombre,
                'usuario' => $abono->usuario->name,
                'fecha' => $abono->created_at->toIso8601String(),
                'anulado' => $abono->anulado_at !== null,
            ]),
            'devoluciones' => $venta->devoluciones->map(fn (Devolucion $devolucion): array => [
                ...$devolucion->only(['id', 'motivo', 'total', 'reembolso']),
                'metodo' => $devolucion->metodo?->nombre,
                'usuario' => $devolucion->usuario->name,
                'fecha' => $devolucion->created_at->toIso8601String(),
            ]),
        ];
    }
}
