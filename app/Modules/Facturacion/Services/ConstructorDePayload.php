<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\DevolucionDetalle;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Models\VentaDetalle;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Arma el cuerpo que se envía a la API. Los importes de cada línea van
 * explícitos: la API los usa tal cual y el total coincide al céntimo.
 */
class ConstructorDePayload
{
    private const string FECHA = 'Y-m-d H:i:s';

    /** SUNAT admite hasta diez decimales en precios unitarios. */
    private const int DECIMALES = 10;

    private const string TASA_IVAP = '4.00';

    /** @return array<string, mixed> */
    public function venta(Venta $venta, string $serie, int $correlativo): array
    {
        $fiado = $venta->fiado();
        $descuento = Dinero::de($venta->descuento);
        $detraccion = $venta->detraccion;

        // SUNAT: con detracción, lo pendiente de pago no incluye lo que se deposita.
        if ($detraccion !== null && ! $fiado->esCero()) {
            $neto = Dinero::de($venta->total)->restar(Dinero::de($detraccion['monto']));
            $fiado = $fiado->esMayorQue($neto) ? $neto : $fiado;
        }

        return array_filter([
            'serie' => $serie,
            'correlativo' => $correlativo,
            'fecha_emision' => $venta->created_at->format(self::FECHA),
            'tipo_moneda' => 'PEN',
            'forma_pago' => $fiado->esCero() ? 'Contado' : 'Credito',
            'cuotas' => $fiado->esCero() ? null : [['monto' => $this->numero($fiado), 'fecha_pago' => $venta->vence_el?->toDateString()]],
            'cliente' => $this->cliente($venta->cliente),
            'items' => $venta->detalles->map(fn (VentaDetalle $detalle): array => $this->item(
                $detalle,
                Cantidad::de($detalle->cantidad),
                Dinero::de($detalle->total),
                Dinero::de($detalle->base),
                Dinero::de($detalle->icbper),
                $venta->igv_tasa,
            ))->all(),
            'detraccion' => $detraccion === null ? null : [
                'cod_bien' => $detraccion['codigo'],
                'porcentaje' => (float) $detraccion['porcentaje'],
                'monto' => (float) $detraccion['monto'],
                'cta_banco' => $detraccion['cuenta'],
            ],
            'observacion' => $descuento->esCero() ? null : "Los precios incluyen un descuento de S/ {$descuento}.",
            'enviar_automatico' => $venta->modo_envio !== ModoEnvioBoletas::Resumen,
            'solo_registro' => $venta->modo_envio === null ? null : $venta->modo_envio === ModoEnvioBoletas::Resumen,
        ], fn (mixed $valor): bool => $valor !== null);
    }

    /** @return array<string, mixed> */
    public function nota(Devolucion $devolucion, Comprobante $afectado, string $motivo, string $serie, int $correlativo, CarbonImmutable $fecha): array
    {
        return [
            'serie' => $serie,
            'correlativo' => $correlativo,
            'fecha_emision' => $fecha->format(self::FECHA),
            'tipo_moneda' => 'PEN',
            'doc_afectado_tipo' => $afectado->tipo->value,
            'doc_afectado_serie' => $afectado->serie,
            'doc_afectado_correlativo' => (string) $afectado->correlativo,
            'cod_motivo' => $motivo,
            'des_motivo' => $devolucion->motivo,
            // El mismo que figura en el comprobante, aunque la ficha haya cambiado.
            'cliente' => $afectado->payload['cliente'],
            'items' => $devolucion->detalles->map(fn (DevolucionDetalle $linea): array => $this->devuelto($linea, $afectado->venta->igv_tasa))->all(),
            'enviar_automatico' => true,
        ];
    }

    /** @return array<string, string> */
    public function cliente(?Cliente $cliente): array
    {
        if ($cliente === null || $cliente->tipo_doc === null || $cliente->num_doc === null) {
            return ['tipo_doc' => '0', 'num_doc' => '99999999', 'razon_social' => 'CONSUMIDOR FINAL'];
        }

        return array_filter([
            'tipo_doc' => $cliente->tipo_doc->value,
            'num_doc' => $cliente->num_doc,
            'razon_social' => $cliente->nombre,
            'direccion' => $cliente->direccion,
        ], filled(...));
    }

    /**
     * Parte de una línea vendida. Se calcula sobre lo acumulado para que la suma de notas sea exacta.
     *
     * @return array<string, mixed>
     */
    private function devuelto(DevolucionDetalle $linea, string $igvTasa): array
    {
        $detalle = $linea->detalle;
        $antes = Cantidad::de((string) DevolucionDetalle::query()
            ->where('venta_detalle_id', $detalle->id)
            ->where('devolucion_id', '<', $linea->devolucion_id)
            ->sum('cantidad'));
        $despues = $antes->sumar(Cantidad::de($linea->cantidad));
        $parte = fn (string $importe): Dinero => $this->proporcion($importe, $despues, $detalle)->restar($this->proporcion($importe, $antes, $detalle));

        return $this->item(
            $detalle,
            Cantidad::de($linea->cantidad),
            Dinero::de($linea->importe),
            $parte($detalle->base),
            $parte($detalle->icbper),
            $igvTasa,
        );
    }

    private function proporcion(string $importe, Cantidad $cantidad, VentaDetalle $detalle): Dinero
    {
        return Dinero::de(BigDecimal::of($importe)->multipliedBy($cantidad->decimal())->dividedBy($detalle->cantidad, Dinero::DECIMALES, RoundingMode::HalfUp));
    }

    /** @return array<string, mixed> */
    private function item(VentaDetalle $detalle, Cantidad $cantidad, Dinero $total, Dinero $base, Dinero $icbper, string $igvTasa): array
    {
        // Precio con impuestos y con el descuento ya aplicado; la bolsa se declara aparte.
        $neto = $total->restar($icbper);
        $impuesto = $neto->restar($base);
        $sinIgv = BigDecimal::of($igvTasa)->isZero();
        $afectacion = $detalle->tip_afe_igv;

        // En el Nuevo RUS no se cobra IGV: la API declara todo como inafecto.
        if ($sinIgv && in_array($afectacion, [AfectacionIgv::Gravado, AfectacionIgv::Ivap], true)) {
            $afectacion = AfectacionIgv::Inafecto;
        }

        $item = [
            'codigo' => $detalle->producto->codigo_interno,
            'descripcion' => Str::limit($detalle->descripcion, 500, ''),
            'unidad' => $detalle->unidad_sunat,
            'cantidad' => $this->numero($cantidad),
            'precio_unitario' => $this->unitario($neto, $cantidad),
            'tip_afe_igv' => $afectacion->value,
            'porcentaje_igv' => (float) match ($afectacion) {
                AfectacionIgv::Gravado => $igvTasa,
                AfectacionIgv::Ivap => self::TASA_IVAP,
                default => '0',
            },
            'mto_valor_unitario' => $this->unitario($base, $cantidad),
            'mto_valor_venta' => $this->numero($base),
            'mto_base_igv' => $this->numero($base),
            'igv' => $this->numero($impuesto),
        ];

        if (! $icbper->esCero()) {
            $item['icbper'] = $this->numero($icbper);
            $item['factor_icbper'] = (float) (string) $icbper->decimal()->dividedBy($cantidad->decimal(), 2, RoundingMode::HalfUp);
        }

        return $item;
    }

    private function unitario(Dinero $importe, Cantidad $cantidad): float
    {
        return (float) (string) $importe->decimal()->dividedBy($cantidad->decimal(), self::DECIMALES, RoundingMode::HalfUp);
    }

    /** La API exige números en el JSON; aquí ya no se opera con ellos. */
    private function numero(Dinero|Cantidad $valor): float
    {
        return (float) (string) $valor;
    }
}
