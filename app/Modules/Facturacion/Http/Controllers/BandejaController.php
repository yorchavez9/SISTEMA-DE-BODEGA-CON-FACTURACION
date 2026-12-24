<?php

namespace App\Modules\Facturacion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Actions\AtenderComprobante;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Enums\TramiteDevolucion;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ComprobanteEvento;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Services\EmisorElectronico;
use App\Modules\Facturacion\Services\RepresentacionImpresa;
use App\Modules\Facturacion\Services\Tramites;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Services\ReglasDeDocumento;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use App\Support\Opciones;
use App\Support\Orden;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Comprobantes de la sucursal activa. Los resúmenes diarios son de toda la empresa. */
class BandejaController extends Controller
{
    private const array FILTROS = ['todos', 'problemas', 'proceso', 'resumen', 'aceptados', 'anulados'];

    /** Horas sin respuesta tras las que se avisa. */
    private const int HORAS_DE_ALERTA = 24;

    public function __construct(private readonly SucursalActiva $activa) {}

    public function index(Request $request): Response
    {
        $sucursal = $this->activa->exigir($request->user());
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'filtro' => ['nullable', 'string'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $buscar = trim($datos['buscar'] ?? '');
        $filtro = in_array($datos['filtro'] ?? '', self::FILTROS, true) ? $datos['filtro'] : 'todos';
        $fecha = $datos['fecha'] ?? '';
        $deSucursal = fn (): Builder => Comprobante::query()->where('sucursal_id', $sucursal->id);
        $conexion = $sucursal->empresa->conexion;

        return Inertia::render('comprobantes/index', [
            'filtros' => ['buscar' => $buscar, 'filtro' => $filtro, 'fecha' => $fecha],
            'avisos' => [
                'verificada' => $conexion?->verificada_at !== null,
                'pausa' => $conexion !== null && ! $conexion->puedeEnviar() ? $conexion->pausa_motivo : null,
                'problemas' => $deSucursal()->whereIn('estado', EstadoComprobante::conProblema())->count(),
                'demorados' => $deSucursal()
                    ->whereIn('estado', EstadoComprobante::enProceso())
                    ->where('created_at', '<', now()->subHours(self::HORAS_DE_ALERTA))
                    ->where(fn ($consulta) => $consulta->whereNot('estado', EstadoComprobante::Pendiente)->orWhereNot('modo_envio', 'resumen')->orWhereNull('modo_envio'))
                    ->count(),
            ],
            // Devoluciones que SUNAT todavía no conoce y que necesitan una decisión.
            'devoluciones' => Devolucion::query()
                ->with(['venta.comprobante'])
                ->whereHas('venta', fn ($venta) => $venta->where('sucursal_id', $sucursal->id))
                ->where(fn ($consulta) => $consulta
                    ->where('tramite', TramiteDevolucion::Fallido)
                    ->orWhere(fn ($pendiente) => $pendiente->where('tramite', TramiteDevolucion::Pendiente)->whereNotNull('tramite_mensaje')))
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (Devolucion $devolucion): array => [
                    ...$devolucion->only(['id', 'total']),
                    'comprobante' => $devolucion->venta->comprobante?->nombre(),
                    'mensaje' => $devolucion->tramite_mensaje,
                    'puede_emitir' => $devolucion->tramite === TramiteDevolucion::Fallido,
                ]),
            'por_resumir' => Comprobante::query()->esperanResumen()
                ->where('empresa_id', $sucursal->empresa_id)
                ->when($conexion, fn ($consulta) => $consulta->where('entorno', $conexion?->entorno))
                ->selectRaw('fecha_emision, count(*) as boletas')
                ->groupBy('fecha_emision')
                ->orderBy('fecha_emision')
                ->toBase()
                ->get()
                ->map(fn (object $dia): array => [
                    'fecha' => $dia->fecha_emision,
                    'boletas' => (int) $dia->boletas,
                    'dias' => Tramites::DIAS_DE_PLAZO - (int) CarbonImmutable::parse($dia->fecha_emision)->diffInDays(today()),
                ]),
            'resumenes' => ResumenDiario::query()->where('empresa_id', $sucursal->empresa_id)->with('usuario')->withCount('comprobantes')->latest('id')->limit(10)->get()
                ->map(fn (ResumenDiario $resumen): array => [
                    ...$resumen->only(['id', 'identificador', 'mensaje']),
                    'fecha' => $resumen->fecha_resumen->toDateString(),
                    'creado' => $resumen->created_at->toIso8601String(),
                    'usuario' => $resumen->usuario?->name,
                    'boletas' => $resumen->comprobantes_count,
                    'estado' => $resumen->estado->value,
                    'estado_nombre' => $resumen->estado->etiqueta(),
                ]),
            'tipos_doc' => Opciones::de(TipoDocumento::class),
            'comprobantes' => $deSucursal()
                ->with(['eventos.usuario', 'afectado', 'resumen'])
                ->when($buscar !== '', fn ($consulta) => $consulta->where(fn ($grupo) => $this->buscar($grupo, $buscar)))
                ->when($fecha !== '', fn ($consulta) => $consulta->whereDate('fecha_emision', $fecha))
                ->when($filtro === 'problemas', fn ($consulta) => $consulta->whereIn('estado', EstadoComprobante::conProblema()))
                ->when($filtro === 'proceso', fn ($consulta) => $consulta->whereIn('estado', EstadoComprobante::enProceso()))
                ->when($filtro === 'resumen', fn ($consulta) => $consulta->esperanResumen())
                ->when($filtro === 'aceptados', fn ($consulta) => $consulta->where('estado', EstadoComprobante::Aceptado))
                ->when($filtro === 'anulados', fn ($consulta) => $consulta->whereIn('estado', [EstadoComprobante::Anulando, EstadoComprobante::Anulado]))
                ->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['numero' => 'fecha_emision', 'total' => 'total']))
                ->paginate(20)
                ->withQueryString()
                ->through($this->fila(...)),
        ]);
    }

    public function archivo(Request $request, Comprobante $comprobante, string $tipo, EmisorElectronico $emisor, RepresentacionImpresa $pdf): HttpResponse
    {
        $this->exigirVisible($request, $comprobante);

        if ($tipo === 'pdf') {
            return $pdf->respuesta($comprobante, 'a4');
        }

        $ruta = $emisor->archivo($comprobante, $tipo);

        return Storage::disk('local')->download($ruta, basename($ruta));
    }

    public function reintentar(Request $request, Comprobante $comprobante, AtenderComprobante $accion): RedirectResponse
    {
        $this->exigirVisible($request, $comprobante);

        $sinDocumento = $request->input('tipo_doc') === '0';
        $tipo = TipoDocumento::tryFrom($request->string('tipo_doc')->toString());
        $esFactura = ($comprobante->afectado ?? $comprobante)->tipo === TipoComprobante::Factura;
        $cliente = $request->validate([
            'tipo_doc' => ['required', $esFactura ? Rule::in([TipoDocumento::Ruc->value]) : Rule::in(['0', ...array_column(TipoDocumento::cases(), 'value')])],
            'num_doc' => $sinDocumento ? ['nullable'] : ['required', 'string', 'bail', ...ReglasDeDocumento::formato($tipo)],
            'razon_social' => $sinDocumento ? ['nullable'] : ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ], [
            'tipo_doc.in' => $esFactura ? 'Una factura necesita un cliente con RUC.' : 'Elige un tipo de documento de la lista.',
            'num_doc.regex' => 'El número no corresponde a ese tipo de documento.',
        ]);

        // La misma regla que al vender: corregir no sirve para dejar anónima una boleta grande.
        $limite = config()->string('bodega.boleta_sin_documento');

        if ($sinDocumento && ! Dinero::de($limite)->esMayorQue(Dinero::de((string) $comprobante->total))) {
            throw new FallaDeFacturacion("Una boleta desde S/ {$limite} necesita un cliente con documento.");
        }

        $accion->reintentar($request->user(), $comprobante, $sinDocumento
            ? ['tipo_doc' => '0', 'num_doc' => '99999999', 'razon_social' => 'CONSUMIDOR FINAL']
            : array_filter($cliente, filled(...)));

        return $this->listo("{$comprobante->nombre()} se está enviando de nuevo.");
    }

    public function enviar(Request $request, Comprobante $comprobante, AtenderComprobante $accion): RedirectResponse
    {
        $this->exigirVisible($request, $comprobante);
        $accion->enviarAhora($request->user(), $comprobante);

        return $this->listo("{$comprobante->nombre()} se está enviando a SUNAT.");
    }

    public function consultar(Request $request, Comprobante $comprobante, AtenderComprobante $accion): RedirectResponse
    {
        $this->exigirVisible($request, $comprobante);
        $accion->adelantar($comprobante);

        return $this->listo('Consulta en curso. El estado se actualizará en unos segundos.');
    }

    public function resumen(Request $request, Tramites $tramites, Auditor $auditor): RedirectResponse
    {
        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(Tramites::DIAS_DE_PLAZO)->toDateString()],
        ], ['fecha.after_or_equal' => 'SUNAT acepta el resumen hasta 7 días después de la emisión.']);

        $empresa = $this->activa->exigir($request->user())->empresa;
        $resumen = $tramites->generarResumen($empresa, CarbonImmutable::parse($datos['fecha']), $request->user());
        $auditor->registrar(AccionAuditada::ResumenGenerado, $request->user(), $resumen, "Resumen del {$resumen->fecha_resumen->format('d/m/Y')}");

        return $this->listo('El resumen se está enviando a SUNAT.');
    }

    public function nota(Request $request, Devolucion $devolucion, Tramites $tramites): RedirectResponse
    {
        abort_unless($devolucion->venta->sucursal_id === $this->activa->exigir($request->user())->id, 403);
        $tramites->notaTrasFallo($devolucion);

        return $this->listo('La nota de crédito se está emitiendo.');
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'info', 'message' => $mensaje]);

        return back(fallback: route('comprobantes.index'));
    }

    private function exigirVisible(Request $request, Comprobante $comprobante): void
    {
        abort_unless($comprobante->sucursal_id === $this->activa->exigir($request->user())->id, 403);
    }

    /**
     * Por número (B001-12), serie, cliente o venta.
     *
     * @param  Builder<Comprobante>  $grupo
     */
    private function buscar(Builder $grupo, string $texto): void
    {
        // Un solo criterio por búsqueda: combinarlos obliga a recorrer todos los comprobantes.
        match (true) {
            preg_match('/^([a-z][a-z0-9]{3})(?:-(\d+))?$/i', $texto, $partes) === 1 && ($this->esSerie($partes[1]) || isset($partes[2])) => $grupo
                ->where('serie', $partes[1])
                ->when($partes[2] ?? null, fn (Builder $consulta, string $numero) => $consulta->where('correlativo', (int) $numero)),
            // Más corto que un DNI: es un número de comprobante o de venta.
            ctype_digit($texto) && strlen($texto) < 8 => $grupo
                ->where(fn (Builder $numero) => $numero->whereIn('serie', Serie::query()->distinct()->pluck('serie'))->where('correlativo', (int) $texto))
                ->orWhere('venta_id', (int) $texto),
            default => $grupo->whereIn('venta_id', Venta::query()->select('id')->whereIn('cliente_id', Cliente::query()->select('id')->buscar($texto))),
        };
    }

    private function esSerie(string $texto): bool
    {
        return Serie::query()->where('serie', $texto)->exists();
    }

    /** @return array<string, mixed> */
    private function fila(Comprobante $comprobante): array
    {
        $espera = $comprobante->esperaResumen();
        $situacion = $comprobante->situacion();

        return [
            ...$comprobante->only(['id', 'venta_id', 'total', 'total_api', 'codigo_sunat', 'mensaje']),
            'nombre' => $comprobante->nombre(),
            'entorno' => $comprobante->entorno->etiqueta(),
            'fecha' => $comprobante->created_at->toIso8601String(),
            'cliente' => $comprobante->payload['cliente'],
            'estado' => $comprobante->estado->value,
            'estado_nombre' => $situacion['etiqueta'],
            'tono' => $situacion['tono'],
            'observaciones' => $comprobante->observacionesSunat(),
            'modo_envio' => $comprobante->modo_envio?->etiqueta(),
            'resumen' => $comprobante->resumen?->identificador,
            'afectado' => $comprobante->afectado?->nombre(),
            'total_distinto' => $comprobante->totalDistinto(),
            'con_ruc' => ($comprobante->afectado ?? $comprobante)->tipo === TipoComprobante::Factura,
            'acciones' => [
                'corregir' => in_array($comprobante->estado, EstadoComprobante::conProblema(), true),
                'enviar' => $espera,
                'consultar' => ! $espera && in_array($comprobante->estado, [EstadoComprobante::PorEmitir, EstadoComprobante::Incierto, EstadoComprobante::Pendiente, EstadoComprobante::Enviado], true),
                'pdf' => $comprobante->tienePdf(),
                'xml' => $comprobante->tieneArchivo('xml'),
                'cdr' => $comprobante->tieneArchivo('cdr'),
            ],
            'eventos' => $comprobante->eventos->map(fn (ComprobanteEvento $evento): array => [
                'id' => $evento->id,
                'estado' => $evento->estado->etiqueta(),
                'mensaje' => $evento->mensaje,
                'usuario' => $evento->usuario?->name,
                'fecha' => $evento->created_at->toIso8601String(),
            ]),
        ];
    }
}
