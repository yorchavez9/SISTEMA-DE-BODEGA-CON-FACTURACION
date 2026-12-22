<?php

namespace App\Modules\Facturacion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Facturacion\Actions\EmitirGuia;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Inventario\Models\Transferencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Guía de remisión de un traslado: se emite en el origen y se ve en ambas sucursales. */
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

    public function emitir(Request $request, Transferencia $transferencia, EmitirGuia $accion): JsonResponse
    {
        abort_unless($this->activa->exigir($request->user())->id === $transferencia->sucursal_origen_id, 403);

        $guia = $accion->ejecutar($request->user(), $transferencia, $this->datos($request));

        // Si la API ya respondió, la guía cambió de estado.
        return response()->json(['guia' => self::resumen($guia->refresh()), 'mensaje' => "{$guia->nombre()} enviada a la API. Se avisará cuando SUNAT responda."]);
    }

    public function corregir(Request $request, GuiaRemision $guia, EmitirGuia $accion): JsonResponse
    {
        abort_unless($this->activa->exigir($request->user())->id === $guia->sucursal_id, 403);

        $accion->corregir($request->user(), $guia, $this->datos($request));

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

    private function exigirVisible(Request $request, GuiaRemision $guia): void
    {
        $sucursal = $this->activa->exigir($request->user());
        $guia->loadMissing('transferencia');

        $this->exigirParticipe($sucursal->id, $guia->transferencia);
    }

    /** Solo las dos sucursales del traslado ven su guía. */
    private function exigirParticipe(int $sucursal, Transferencia $transferencia): void
    {
        if ($sucursal !== $transferencia->sucursal_origen_id && $sucursal !== $transferencia->sucursal_destino_id) {
            abort(403);
        }
    }
}
