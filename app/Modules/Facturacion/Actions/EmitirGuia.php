<?php

namespace App\Modules\Facturacion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\Emision;
use App\Modules\Inventario\Enums\EstadoTransferencia;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Inventario\Models\TransferenciaDetalle;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Cantidad;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guía de remisión remitente (09) de un traslado entre sucursales de la misma
 * empresa: motivo 04 y transporte privado (vehículo y conductor propios).
 */
class EmitirGuia
{
    public function __construct(
        private readonly Emision $emision,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array{fecha_traslado: string, peso_total: string, num_bultos: int|null, placa: string, conductor_dni: string, conductor_nombres: string, conductor_apellidos: string, conductor_licencia: string, nota: string|null}  $datos
     */
    public function ejecutar(User $usuario, Transferencia $transferencia, array $datos): GuiaRemision
    {
        $transferencia->loadMissing(['origen.empresa', 'destino', 'detalles.producto.unidad']);
        $origen = $transferencia->origen;
        $this->comprobar($transferencia);

        $serie = $this->emision->serie($origen, TipoComprobante::GuiaRemision)
            ?? throw new FallaDeFacturacion("{$origen->nombre} todavía no puede emitir guías. Crea una serie de guía de remisión (como T001) para esta sucursal en Configuración, Empresas, y revisa la conexión con la API.");

        $guia = DB::transaction(function () use ($usuario, $transferencia, $datos, $serie): GuiaRemision {
            Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);

            if ($this->tieneGuia($transferencia)) {
                throw new FallaDeFacturacion('Este traslado ya tiene una guía de remisión.');
            }

            $serie = Serie::query()->lockForUpdate()->findOrFail($serie->id);
            $numero = $serie->ultimo_correlativo + 1;
            $serie->update(['ultimo_correlativo' => $numero]);

            return GuiaRemision::query()->create([
                'empresa_id' => $serie->empresa_id,
                'sucursal_id' => $transferencia->sucursal_origen_id,
                'transferencia_id' => $transferencia->id,
                'serie_id' => $serie->id,
                'user_id' => $usuario->id,
                'entorno' => $serie->entorno,
                'serie' => $serie->serie,
                'correlativo' => $numero,
                'fecha_traslado' => $datos['fecha_traslado'],
                'payload' => $this->payload($transferencia, $datos, $serie->serie, $numero),
                'clave' => (string) Str::uuid(),
                'estado' => EstadoGuia::PorEmitir,
                'proximo_intento_at' => now(),
            ]);
        });

        ProcesarGuia::dispatch($guia->id);
        $this->auditor->registrar(AccionAuditada::GuiaEmitida, $usuario, $guia, $guia->nombre(), despues: ['traslado' => $transferencia->id]);

        return $guia;
    }

    /**
     * La API no la creó por un dato que no admite: se corrige y se vuelve a
     * enviar con el mismo número, que SUNAT todavía no conoce.
     *
     * @param  array{fecha_traslado: string, peso_total: string, num_bultos: int|null, placa: string, conductor_dni: string, conductor_nombres: string, conductor_apellidos: string, conductor_licencia: string, nota: string|null}  $datos
     */
    public function corregir(User $usuario, GuiaRemision $guia, array $datos): GuiaRemision
    {
        $transferencia = $guia->transferencia->load(['origen.empresa', 'destino', 'detalles.producto.unidad']);

        DB::transaction(function () use ($guia, $transferencia, $datos): void {
            $actual = GuiaRemision::query()->lockForUpdate()->findOrFail($guia->id);

            if ($actual->estado !== EstadoGuia::ErrorDatos) {
                throw new FallaDeFacturacion('Esta guía no necesita correcciones.');
            }

            $guia->update([
                'fecha_traslado' => $datos['fecha_traslado'],
                'payload' => $this->payload($transferencia, $datos, $guia->serie, $guia->correlativo),
                // Otro cuerpo necesita otra clave: la API no confunde los envíos.
                'clave' => (string) Str::uuid(),
                'estado' => EstadoGuia::PorEmitir,
                'mensaje' => null,
                'intentos' => 0,
                'proximo_intento_at' => now(),
            ]);
        });

        ProcesarGuia::dispatch($guia->id);
        $this->auditor->registrar(AccionAuditada::GuiaCorregida, $usuario, $guia, $guia->nombre());

        return $guia;
    }

    public function tieneGuia(Transferencia $transferencia): bool
    {
        return GuiaRemision::query()->where('transferencia_id', $transferencia->id)
            ->where('estado', '!=', EstadoGuia::Rechazada)->exists();
    }

    private function comprobar(Transferencia $transferencia): void
    {
        if ($transferencia->estado !== EstadoTransferencia::Enviada) {
            throw new FallaDeFacturacion('La guía se emite mientras la mercadería está en camino.');
        }

        $empresa = $transferencia->origen->empresa;

        if (blank($empresa->ruc) || blank($empresa->razon_social)) {
            throw new FallaDeFacturacion('Falta el RUC o la razón social de la empresa en Configuración.');
        }

        foreach ([$transferencia->origen, $transferencia->destino] as $sucursal) {
            if (blank($sucursal->direccion) || preg_match('/^\d{6}$/', (string) $sucursal->ubigeo) !== 1) {
                throw new FallaDeFacturacion("Falta la dirección o el ubigeo de {$sucursal->nombre} en Configuración, Empresas.");
            }
        }
    }

    /**
     * Con los nombres de campos de la API (StoreDispatchGuideRequest).
     *
     * @param  array{fecha_traslado: string, peso_total: string, num_bultos: int|null, placa: string, conductor_dni: string, conductor_nombres: string, conductor_apellidos: string, conductor_licencia: string, nota: string|null}  $datos
     * @return array<string, mixed>
     */
    private function payload(Transferencia $transferencia, array $datos, string $serie, int $numero): array
    {
        $empresa = $transferencia->origen->empresa;
        $punto = fn (Sucursal $sucursal, string $lado): array => [
            "{$lado}_ubigeo" => (string) $sucursal->ubigeo,
            "{$lado}_direccion" => (string) $sucursal->direccion,
            "{$lado}_ruc" => (string) $empresa->ruc,
            "{$lado}_cod_local" => $sucursal->cod_local,
        ];

        return array_filter([
            'tipo_documento' => TipoComprobante::GuiaRemision->value,
            'serie' => $serie,
            'correlativo' => $numero,
            'fecha_emision' => now()->toDateString(),
            'observacion' => $datos['nota'] ?: null,
            // Motivo 04: el destinatario es la misma empresa.
            'destinatario' => ['tipo_doc' => '6', 'num_doc' => (string) $empresa->ruc, 'razon_social' => (string) $empresa->razon_social],
            'cod_traslado' => '04',
            'mod_traslado' => '02',
            'fecha_traslado' => $datos['fecha_traslado'],
            'peso_total' => (float) $datos['peso_total'],
            'und_peso_total' => 'KGM',
            'num_bultos' => $datos['num_bultos'],
            ...$punto($transferencia->origen, 'partida'),
            ...$punto($transferencia->destino, 'llegada'),
            'vehiculo' => ['placa' => $datos['placa']],
            'conductor' => [
                'tipo_doc' => '1',
                'num_doc' => $datos['conductor_dni'],
                'tipo' => 'Principal',
                'nombres' => $datos['conductor_nombres'],
                'apellidos' => $datos['conductor_apellidos'],
                'licencia' => $datos['conductor_licencia'],
            ],
            'items' => $transferencia->detalles->map(fn (TransferenciaDetalle $detalle): array => [
                'descripcion' => $detalle->producto->nombre,
                'cantidad' => (float) Cantidad::de($detalle->cantidad_enviada)->decimal()->toFloat(),
                'unidad' => $detalle->producto->unidad->codigo_sunat,
                'codigo' => (string) $detalle->producto->codigo_interno,
            ])->values()->all(),
        ], fn (mixed $valor): bool => $valor !== null);
    }
}
