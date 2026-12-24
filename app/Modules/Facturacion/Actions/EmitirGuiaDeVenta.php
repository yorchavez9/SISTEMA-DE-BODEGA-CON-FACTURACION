<?php

namespace App\Modules\Facturacion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\Emision;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Support\Cantidad;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guía de remisión remitente (09) del reparto de una venta al cliente: motivo
 * 01 y transporte privado. En moto o auto (vehículos M1 o L) va con el
 * indicador M1L y no exige placa ni conductor.
 *
 * @phpstan-type DatosReparto array{fecha_traslado: string, peso_total: string, num_bultos: int|null, m1l: bool, placa: string|null, conductor_dni: string|null, conductor_nombres: string|null, conductor_apellidos: string|null, conductor_licencia: string|null, llegada_direccion: string, llegada_ubigeo: string, nota: string|null}
 */
class EmitirGuiaDeVenta
{
    public const string INDICADOR_M1L = 'SUNAT_Envio_IndicadorTrasladoVehiculoM1L';

    public function __construct(
        private readonly Emision $emision,
        private readonly Auditor $auditor,
    ) {}

    /** @param  DatosReparto  $datos */
    public function ejecutar(User $usuario, Venta $venta, array $datos): GuiaRemision
    {
        $this->cargar($venta);
        $this->comprobar($venta);

        $serie = $this->emision->serie($venta->sucursal, TipoComprobante::GuiaRemision)
            ?? throw new FallaDeFacturacion("{$venta->sucursal->nombre} todavía no puede emitir guías. Crea una serie de guía de remisión (como T001) para esta sucursal en Configuración, Empresas, y revisa la conexión con la API.");

        $guia = DB::transaction(function () use ($usuario, $venta, $datos, $serie): GuiaRemision {
            Venta::query()->lockForUpdate()->findOrFail($venta->id);

            if ($this->tieneGuia($venta)) {
                throw new FallaDeFacturacion('Esta venta ya tiene una guía de remisión.');
            }

            $serie = Serie::query()->lockForUpdate()->findOrFail($serie->id);
            $numero = $serie->ultimo_correlativo + 1;
            $serie->update(['ultimo_correlativo' => $numero]);

            return GuiaRemision::query()->create([
                'empresa_id' => $serie->empresa_id,
                'sucursal_id' => $venta->sucursal_id,
                'venta_id' => $venta->id,
                'serie_id' => $serie->id,
                'user_id' => $usuario->id,
                'entorno' => $serie->entorno,
                'serie' => $serie->serie,
                'correlativo' => $numero,
                'fecha_traslado' => $datos['fecha_traslado'],
                'payload' => $this->payload($venta, $datos, $serie->serie, $numero),
                'clave' => (string) Str::uuid(),
                'estado' => EstadoGuia::PorEmitir,
                'proximo_intento_at' => now(),
            ]);
        });

        ProcesarGuia::dispatch($guia->id);
        $this->auditor->registrar(AccionAuditada::GuiaEmitida, $usuario, $guia, $guia->nombre(), despues: ['venta' => $venta->id]);

        return $guia;
    }

    /**
     * La API no la creó por un dato que no admite: se corrige y se vuelve a
     * enviar con el mismo número, que SUNAT todavía no conoce.
     *
     * @param  DatosReparto  $datos
     */
    public function corregir(User $usuario, GuiaRemision $guia, array $datos): GuiaRemision
    {
        $venta = $this->cargar($guia->venta()->firstOrFail());

        DB::transaction(function () use ($guia, $venta, $datos): void {
            $actual = GuiaRemision::query()->lockForUpdate()->findOrFail($guia->id);

            if ($actual->estado !== EstadoGuia::ErrorDatos) {
                throw new FallaDeFacturacion('Esta guía no necesita correcciones.');
            }

            $guia->update([
                'fecha_traslado' => $datos['fecha_traslado'],
                'payload' => $this->payload($venta, $datos, $guia->serie, $guia->correlativo),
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

    public function tieneGuia(Venta $venta): bool
    {
        return GuiaRemision::query()->where('venta_id', $venta->id)
            ->where('estado', '!=', EstadoGuia::Rechazada)->exists();
    }

    /** Por qué no se puede emitir, o nulo si se puede. */
    public function motivoParaNoEmitir(Venta $venta): ?string
    {
        $this->cargar($venta);

        return match (true) {
            $venta->es_deuda_anterior => 'Una deuda anterior no es una venta: no lleva guía.',
            $venta->cliente === null || blank($venta->cliente->num_doc) || $venta->cliente->tipo_doc === null => 'La guía va a nombre del cliente: la venta debe tener un cliente con DNI o RUC.',
            $this->lineas($venta) === [] => 'Ya no quedan productos por entregar: se devolvieron todos.',
            default => null,
        };
    }

    private function comprobar(Venta $venta): void
    {
        if (($motivo = $this->motivoParaNoEmitir($venta)) !== null) {
            throw new FallaDeFacturacion($motivo);
        }

        $empresa = $venta->sucursal->empresa;

        if (blank($empresa->ruc) || blank($empresa->razon_social)) {
            throw new FallaDeFacturacion('Falta el RUC o la razón social de la empresa en Configuración.');
        }

        if ($venta->cliente?->num_doc === $empresa->ruc) {
            throw new FallaDeFacturacion('El cliente no puede ser tu propia empresa: para mover mercadería entre sucursales usa una transferencia.');
        }

        if (blank($venta->sucursal->direccion) || preg_match('/^\d{6}$/', (string) $venta->sucursal->ubigeo) !== 1) {
            throw new FallaDeFacturacion("Falta la dirección o el ubigeo de {$venta->sucursal->nombre} en Configuración, Empresas.");
        }
    }

    private function cargar(Venta $venta): Venta
    {
        return $venta->loadMissing(['sucursal.empresa', 'cliente', 'comprobante', 'detalles.producto']);
    }

    /** @return list<array{descripcion: string, cantidad: float, unidad: string, codigo: string}> Lo que sale: lo vendido menos lo devuelto. */
    private function lineas(Venta $venta): array
    {
        return array_values($venta->detalles
            ->map(fn (VentaDetalle $detalle): array => [
                'descripcion' => $detalle->descripcion,
                'cantidad' => Cantidad::de($detalle->cantidad)->restar(Cantidad::de($detalle->devuelta)),
                'unidad' => $detalle->unidad_sunat,
                'codigo' => (string) $detalle->producto->codigo_interno,
            ])
            ->filter(fn (array $linea): bool => $linea['cantidad']->esMayorQue(Cantidad::de('0')))
            ->map(fn (array $linea): array => [...$linea, 'cantidad' => $linea['cantidad']->decimal()->toFloat()])
            ->all());
    }

    /**
     * Con los nombres de campos de la API (StoreDispatchGuideRequest).
     *
     * @param  DatosReparto  $datos
     * @return array<string, mixed>
     */
    private function payload(Venta $venta, array $datos, string $serie, int $numero): array
    {
        $sucursal = $venta->sucursal;
        $cliente = $venta->cliente;
        $comprobante = $venta->comprobante;
        $conductor = $datos['conductor_dni'] === null ? null : [
            'tipo_doc' => TipoDocumento::Dni->value,
            'num_doc' => $datos['conductor_dni'],
            'tipo' => 'Principal',
            'nombres' => (string) $datos['conductor_nombres'],
            'apellidos' => (string) $datos['conductor_apellidos'],
            'licencia' => (string) $datos['conductor_licencia'],
        ];

        return array_filter([
            'tipo_documento' => TipoComprobante::GuiaRemision->value,
            'serie' => $serie,
            'correlativo' => $numero,
            'fecha_emision' => now()->toDateString(),
            'observacion' => $datos['nota'] ?: null,
            'destinatario' => ['tipo_doc' => $cliente?->tipo_doc?->value, 'num_doc' => (string) $cliente?->num_doc, 'razon_social' => (string) $cliente?->nombre],
            // Motivo 01: venta.
            'cod_traslado' => '01',
            'mod_traslado' => '02',
            'indicadores' => $datos['m1l'] ? [self::INDICADOR_M1L] : null,
            'fecha_traslado' => $datos['fecha_traslado'],
            'peso_total' => (float) $datos['peso_total'],
            'und_peso_total' => 'KGM',
            'num_bultos' => $datos['num_bultos'],
            'partida_ubigeo' => (string) $sucursal->ubigeo,
            'partida_direccion' => (string) $sucursal->direccion,
            'partida_ruc' => (string) $sucursal->empresa->ruc,
            'partida_cod_local' => $sucursal->cod_local,
            'llegada_ubigeo' => $datos['llegada_ubigeo'],
            'llegada_direccion' => $datos['llegada_direccion'],
            'vehiculo' => $datos['placa'] === null ? null : ['placa' => $datos['placa']],
            'conductor' => $conductor,
            // La boleta o factura de lo que se entrega, solo si SUNAT ya la aceptó.
            'doc_relacionado' => $comprobante?->estado !== EstadoComprobante::Aceptado || ! in_array($comprobante->tipo, [TipoComprobante::Factura, TipoComprobante::Boleta], true) ? null : [[
                'tipo_codigo' => $comprobante->tipo->value,
                'numero' => "{$comprobante->serie}-{$comprobante->correlativo}",
                'ruc_emisor' => (string) $sucursal->empresa->ruc,
            ]],
            'items' => $this->lineas($venta),
        ], fn (mixed $valor): bool => $valor !== null);
    }
}
