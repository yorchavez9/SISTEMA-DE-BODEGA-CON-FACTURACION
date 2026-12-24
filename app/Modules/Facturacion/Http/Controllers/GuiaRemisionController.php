<?php

namespace App\Modules\Facturacion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Actions\EmitirGuia;
use App\Modules\Facturacion\Actions\EmitirGuiaDeVenta;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Guía de remisión de un traslado (se emite en el origen y se ve en ambas
 * sucursales) o del reparto de una venta (en la sucursal que vendió).
 */
class GuiaRemisionController extends Controller
{
    public function __construct(private readonly SucursalActiva $activa) {}

    public function ver(Request $request, Transferencia $transferencia, EmitirGuia $accion): JsonResponse
    {
        $sucursal = $this->activa->exigir($request->user());
        $this->exigirParticipe($sucursal->id, $transferencia);

        $guia = GuiaRemision::query()->where('transferencia_id', $transferencia->id)->latest('id')->first();
        // Lo último que se usó en la empresa: casi siempre es el mismo vehículo y conductor.
        $anterior = GuiaRemision::query()->where('empresa_id', $sucursal->empresa_id)->latest('id')->first();
        $conductor = is_array($anterior?->payload['conductor'] ?? null) ? $anterior->payload['conductor'] : [];

        return response()->json([
            'guia' => $guia === null ? null : self::resumen($guia),
            'es_origen' => $transferencia->sucursal_origen_id === $sucursal->id,
            'puede_emitir' => $transferencia->sucursal_origen_id === $sucursal->id && ! $accion->tieneGuia($transferencia),
            'sugerido' => [
                'placa' => $anterior->payload['vehiculo']['placa'] ?? '',
                'conductor_dni' => $conductor['num_doc'] ?? '',
                'conductor_nombres' => $conductor['nombres'] ?? '',
                'conductor_apellidos' => $conductor['apellidos'] ?? '',
                'conductor_licencia' => $conductor['licencia'] ?? '',
            ],
        ]);
    }

    public function verDeVenta(Request $request, Venta $venta, EmitirGuiaDeVenta $accion): JsonResponse
    {
        $sucursal = $this->exigirVenta($request, $venta);
        $venta->loadMissing('cliente');

        $guia = GuiaRemision::query()->where('venta_id', $venta->id)->latest('id')->first();
        // Lo último que se usó en un reparto: casi siempre es la misma moto o el mismo vehículo.
        $anterior = GuiaRemision::query()->where('empresa_id', $sucursal->empresa_id)->whereNotNull('venta_id')->latest('id')->first();
        $sugerido = $anterior === null ? null : self::resumen($anterior)['datos'];
        $motivo = $accion->motivoParaNoEmitir($venta);

        return response()->json([
            'guia' => $guia === null ? null : self::resumen($guia),
            'es_origen' => true,
            'puede_emitir' => $motivo === null && ! $accion->tieneGuia($venta),
            'motivo' => $motivo,
            'destinatario' => $venta->cliente === null ? null : trim("{$venta->cliente->nombre} · {$venta->cliente->num_doc}", ' ·'),
            'sugerido' => [
                'm1l' => $sugerido['m1l'] ?? true,
                'placa' => $sugerido['placa'] ?? '',
                'conductor_dni' => $sugerido['conductor_dni'] ?? '',
                'conductor_nombres' => $sugerido['conductor_nombres'] ?? '',
                'conductor_apellidos' => $sugerido['conductor_apellidos'] ?? '',
                'conductor_licencia' => $sugerido['conductor_licencia'] ?? '',
                // El cliente suele estar en el mismo distrito que la bodega.
                'llegada_direccion' => (string) $venta->cliente?->direccion,
                'llegada_ubigeo' => (string) $sucursal->ubigeo,
            ],
        ]);
    }

    public function emitirDeVenta(Request $request, Venta $venta, EmitirGuiaDeVenta $accion): JsonResponse
    {
        $this->exigirVenta($request, $venta);

        $guia = $accion->ejecutar($request->user(), $venta, $this->datosReparto($request));

        return response()->json(['guia' => self::resumen($guia->refresh()), 'mensaje' => "{$guia->nombre()} enviada a la API. Se avisará cuando SUNAT responda."]);
    }

    public function emitir(Request $request, Transferencia $transferencia, EmitirGuia $accion): JsonResponse
    {
        abort_unless($this->activa->exigir($request->user())->id === $transferencia->sucursal_origen_id, 403);

        $guia = $accion->ejecutar($request->user(), $transferencia, $this->datos($request));

        // Si la API ya respondió, la guía cambió de estado.
        return response()->json(['guia' => self::resumen($guia->refresh()), 'mensaje' => "{$guia->nombre()} enviada a la API. Se avisará cuando SUNAT responda."]);
    }

    public function corregir(Request $request, GuiaRemision $guia, EmitirGuia $accion, EmitirGuiaDeVenta $reparto): JsonResponse
    {
        $this->exigirVisible($request, $guia);
        abort_unless($this->activa->exigir($request->user())->id === $guia->sucursal_id, 403);

        if ($guia->venta_id !== null) {
            $reparto->corregir($request->user(), $guia, $this->datosReparto($request));
        } else {
            $accion->corregir($request->user(), $guia, $this->datos($request));
        }

        return response()->json(['guia' => self::resumen($guia->refresh()), 'mensaje' => "{$guia->nombre()} corregida y enviada de nuevo."]);
    }

    /** Adelanta la próxima consulta en lugar de esperar al proceso programado. */
    public function consultar(Request $request, GuiaRemision $guia): JsonResponse
    {
        $this->exigirVisible($request, $guia);

        if ($guia->estado->enProceso()) {
            $guia->update(['proximo_intento_at' => now()]);
            ProcesarGuia::dispatchSync($guia->id);
        }

        return response()->json(['guia' => self::resumen($guia->refresh())]);
    }

    public function pdf(Request $request, GuiaRemision $guia, ApiSunatClient $api): Response
    {
        $this->exigirVisible($request, $guia);
        $conexion = ConexionFacturacion::deEmpresa($guia->empresa_id);

        if ($guia->api_id === null || $conexion?->verificada_at === null || $conexion->entorno !== $guia->entorno) {
            throw new FallaDeFacturacion('El PDF todavía no está disponible.');
        }

        return response($api->pdfGuia($conexion, $guia->api_id), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$guia->serie}-{$guia->correlativo}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    public static function resumen(GuiaRemision $guia): array
    {
        $payload = $guia->payload;
        $llegada = $guia->venta_id === null ? [] : [
            'm1l' => in_array(EmitirGuiaDeVenta::INDICADOR_M1L, (array) ($payload['indicadores'] ?? []), true),
            'llegada_direccion' => (string) ($payload['llegada_direccion'] ?? ''),
            'llegada_ubigeo' => (string) ($payload['llegada_ubigeo'] ?? ''),
            'destinatario' => (string) ($payload['destinatario']['razon_social'] ?? ''),
        ];

        return [
            'id' => $guia->id,
            'nombre' => $guia->nombre(),
            'estado' => $guia->estado->value,
            'estado_nombre' => $guia->estado->etiqueta(),
            'en_proceso' => $guia->estado->enProceso(),
            'mensaje' => $guia->mensaje,
            'codigo_sunat' => $guia->codigo_sunat,
            'pdf' => $guia->api_id !== null,
            'fecha_traslado' => $guia->fecha_traslado->toDateString(),
            'datos' => [
                'fecha_traslado' => $guia->fecha_traslado->toDateString(),
                'peso_total' => (string) ($payload['peso_total'] ?? ''),
                'num_bultos' => $payload['num_bultos'] ?? null,
                'placa' => $payload['vehiculo']['placa'] ?? '',
                'conductor_dni' => $payload['conductor']['num_doc'] ?? '',
                'conductor_nombres' => $payload['conductor']['nombres'] ?? '',
                'conductor_apellidos' => $payload['conductor']['apellidos'] ?? '',
                'conductor_licencia' => $payload['conductor']['licencia'] ?? '',
                'nota' => $payload['observacion'] ?? '',
                ...$llegada,
            ],
        ];
    }

    /**
     * Con las reglas de la API para la guía remitente con vehículo propio.
     *
     * @return array{fecha_traslado: string, peso_total: string, num_bultos: int|null, placa: string, conductor_dni: string, conductor_nombres: string, conductor_apellidos: string, conductor_licencia: string, nota: string|null}
     */
    private function datos(Request $request): array
    {
        $request->merge([
            'placa' => strtoupper((string) preg_replace('/[\s-]/', '', (string) $request->input('placa'))),
            'conductor_licencia' => strtoupper(trim((string) $request->input('conductor_licencia'))),
        ]);

        $datos = $request->validate([
            'fecha_traslado' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(30)->toDateString()],
            'peso_total' => ['required', 'decimal:0,3', 'gt:0', 'max:99999'],
            'num_bultos' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'placa' => ['required', 'regex:/^[A-Z0-9]{6,8}$/'],
            'conductor_dni' => ['required', 'digits:8'],
            'conductor_nombres' => ['required', 'string', 'max:100'],
            'conductor_apellidos' => ['required', 'string', 'max:100'],
            'conductor_licencia' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/'],
            'nota' => ['nullable', 'string', 'max:500'],
        ], [
            'fecha_traslado.after_or_equal' => 'El traslado no puede empezar antes de hoy.',
            'placa.regex' => 'Escribe la placa con 6 a 8 letras o números, sin guion: ABC123.',
            'conductor_dni.digits' => 'El DNI del conductor tiene 8 dígitos.',
            'conductor_licencia.regex' => 'La licencia lleva solo letras y números, como Q12345678.',
        ]);

        return [
            'fecha_traslado' => $datos['fecha_traslado'],
            'peso_total' => (string) $datos['peso_total'],
            'num_bultos' => isset($datos['num_bultos']) ? (int) $datos['num_bultos'] : null,
            'placa' => $datos['placa'],
            'conductor_dni' => $datos['conductor_dni'],
            'conductor_nombres' => trim($datos['conductor_nombres']),
            'conductor_apellidos' => trim($datos['conductor_apellidos']),
            'conductor_licencia' => $datos['conductor_licencia'],
            'nota' => filled($datos['nota'] ?? null) ? trim($datos['nota']) : null,
        ];
    }

    /**
     * Con las reglas de la API para el reparto: en moto o auto (M1L) la placa
     * es opcional y no hace falta conductor; con otro vehículo, ambos.
     *
     * @return array{fecha_traslado: string, peso_total: string, num_bultos: int|null, m1l: bool, placa: string|null, conductor_dni: string|null, conductor_nombres: string|null, conductor_apellidos: string|null, conductor_licencia: string|null, llegada_direccion: string, llegada_ubigeo: string, nota: string|null}
     */
    private function datosReparto(Request $request): array
    {
        $request->merge([
            'placa' => strtoupper((string) preg_replace('/[\s-]/', '', (string) $request->input('placa'))) ?: null,
            'conductor_licencia' => strtoupper(trim((string) $request->input('conductor_licencia'))) ?: null,
            'conductor_dni' => trim((string) $request->input('conductor_dni')) ?: null,
        ]);
        $conConductor = ! $request->boolean('m1l');

        $datos = $request->validate([
            'fecha_traslado' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(30)->toDateString()],
            'peso_total' => ['required', 'decimal:0,3', 'gt:0', 'max:99999'],
            'num_bultos' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'm1l' => ['required', 'boolean'],
            'placa' => [Rule::requiredIf($conConductor), 'nullable', 'regex:/^[A-Z0-9]{6,8}$/'],
            'conductor_dni' => [Rule::requiredIf($conConductor), 'nullable', 'digits:8'],
            'conductor_nombres' => [Rule::requiredIf($conConductor), 'nullable', 'string', 'max:100'],
            'conductor_apellidos' => [Rule::requiredIf($conConductor), 'nullable', 'string', 'max:100'],
            'conductor_licencia' => [Rule::requiredIf($conConductor), 'nullable', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/'],
            'llegada_direccion' => ['required', 'string', 'max:500'],
            'llegada_ubigeo' => ['required', 'digits:6'],
            'nota' => ['nullable', 'string', 'max:500'],
        ], [
            'fecha_traslado.after_or_equal' => 'El traslado no puede empezar antes de hoy.',
            'placa.regex' => 'Escribe la placa con 6 a 8 letras o números, sin guion: ABC123.',
            'conductor_dni.digits' => 'El DNI del conductor tiene 8 dígitos.',
            'conductor_licencia.regex' => 'La licencia lleva solo letras y números, como Q12345678.',
            'llegada_ubigeo.digits' => 'El ubigeo del distrito tiene 6 dígitos, como 150101.',
        ]);

        // En moto o auto el conductor no viaja en la guía: solo la placa, si se dio.
        $conductor = fn (string $campo): ?string => $conConductor && filled($datos[$campo] ?? null) ? trim((string) $datos[$campo]) : null;

        return [
            'fecha_traslado' => $datos['fecha_traslado'],
            'peso_total' => (string) $datos['peso_total'],
            'num_bultos' => isset($datos['num_bultos']) ? (int) $datos['num_bultos'] : null,
            'm1l' => ! $conConductor,
            'placa' => $datos['placa'] ?? null,
            'conductor_dni' => $conductor('conductor_dni'),
            'conductor_nombres' => $conductor('conductor_nombres'),
            'conductor_apellidos' => $conductor('conductor_apellidos'),
            'conductor_licencia' => $conductor('conductor_licencia'),
            'llegada_direccion' => trim($datos['llegada_direccion']),
            'llegada_ubigeo' => $datos['llegada_ubigeo'],
            'nota' => filled($datos['nota'] ?? null) ? trim($datos['nota']) : null,
        ];
    }

    private function exigirVisible(Request $request, GuiaRemision $guia): void
    {
        if ($guia->venta_id !== null) {
            $this->exigirVenta($request, $guia->venta()->firstOrFail());

            return;
        }

        abort_unless($request->user()->can(Permiso::TransferenciasGestionar->value), 403);
        $sucursal = $this->activa->exigir($request->user());
        $this->exigirParticipe($sucursal->id, $guia->transferencia()->firstOrFail());
    }

    /** La ve quien cobra en la sucursal de la venta, si la venta es suya o puede ver todas. */
    private function exigirVenta(Request $request, Venta $venta): Sucursal
    {
        $usuario = $request->user();
        $sucursal = $this->activa->exigir($usuario);

        abort_unless(
            $usuario->can(Permiso::VentasCobrar->value)
                && $sucursal->id === $venta->sucursal_id
                && ($venta->user_id === $usuario->id || $usuario->can(Permiso::VentasVerTodas->value)),
            403,
        );

        return $sucursal;
    }

    /** Solo las dos sucursales del traslado ven su guía. */
    private function exigirParticipe(int $sucursal, Transferencia $transferencia): void
    {
        if ($sucursal !== $transferencia->sucursal_origen_id && $sucursal !== $transferencia->sucursal_destino_id) {
            abort(403);
        }
    }
}
