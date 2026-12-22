<?php

namespace App\Modules\Facturacion\Actions;

use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Services\ConstructorDePayload;
use App\Modules\Facturacion\Services\Emision;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use Closure;
use Illuminate\Support\Str;

/**
 * Toma el siguiente número de la serie y deja el comprobante listo para enviar.
 * Se llama dentro de la transacción de la venta o de la nota; el envío empieza
 * cuando esta se confirma.
 */
class ReservarComprobante
{
    public function __construct(
        private readonly Emision $emision,
        private readonly ConstructorDePayload $payload,
    ) {}

    public function venta(Venta $venta): ?Comprobante
    {
        if ($venta->tipo_documento === DocumentoVenta::Nota) {
            return null;
        }

        $tipo = TipoComprobante::from($venta->tipo_documento->value);
        $serie = $this->emision->serie($venta->sucursal, $tipo)
            ?? throw new OperacionDeVentaInvalida("Esta sucursal todavía no puede emitir {$tipo->etiqueta()}. Revisa la conexión, el régimen y las series de su empresa en Configuración, Empresas.");
        $venta->load(['cliente', 'detalles.producto', 'pagos']);

        return $this->guardar($serie, fn (int $numero): array => [
            'sucursal_id' => $venta->sucursal_id,
            'venta_id' => $venta->id,
            'tipo' => $tipo,
            'modo_envio' => $venta->modo_envio,
            'fecha_emision' => $venta->created_at,
            'total' => $venta->total,
            'payload' => $this->payload->venta($venta, $serie->serie, $numero),
        ]);
    }

    public function nota(Devolucion $devolucion, Comprobante $afectado, Serie $serie): Comprobante
    {
        $devolucion->load(['detalles.detalle.producto', 'venta']);
        $motivo = match (true) {
            $devolucion->total === $afectado->total => '06',
            default => '07',
        };
        $fecha = now()->toImmutable();

        return $this->guardar($serie, fn (int $numero): array => [
            'sucursal_id' => $afectado->sucursal_id,
            'venta_id' => $afectado->venta_id,
            'devolucion_id' => $devolucion->id,
            'comprobante_afectado_id' => $afectado->id,
            'tipo' => TipoComprobante::NotaCredito,
            'fecha_emision' => $fecha,
            'total' => $devolucion->total,
            'payload' => $this->payload->nota($devolucion, $afectado, $motivo, $serie->serie, $numero, $fecha),
        ]);
    }

    /** @param  Closure(int): array<string, mixed>  $datos */
    private function guardar(Serie $serie, Closure $datos): Comprobante
    {
        $serie = Serie::query()->lockForUpdate()->findOrFail($serie->id);
        $numero = $serie->ultimo_correlativo + 1;
        $serie->update(['ultimo_correlativo' => $numero]);

        $comprobante = new Comprobante([
            ...$datos($numero),
            'serie_id' => $serie->id,
            'serie' => $serie->serie,
            'correlativo' => $numero,
            'empresa_id' => $serie->empresa_id,
            'entorno' => $serie->entorno,
            'clave' => (string) Str::uuid(),
            'proximo_intento_at' => now(),
        ]);
        $comprobante->pasarA(EstadoComprobante::PorEmitir);
        ProcesarComprobante::dispatch($comprobante->id)->afterCommit();

        return $comprobante;
    }
}
