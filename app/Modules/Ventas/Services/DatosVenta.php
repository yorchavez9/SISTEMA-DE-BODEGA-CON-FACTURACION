<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Support\Dinero;
use Carbon\CarbonImmutable;

/** Venta ya validada, con precios tomados de la base de datos. */
final readonly class DatosVenta
{
    /**
     * @param  list<LineaVenta>  $lineas
     * @param  list<array{metodo: MetodoPago, recibido: Dinero, referencia: string|null}>  $entregas
     * @param  CarbonImmutable|null  $venceEl  Si tiene fecha, lo que falte pagar se fía.
     */
    public function __construct(
        public string $uuid,
        public DocumentoVenta $documento,
        public ?ModoEnvioBoletas $modoEnvio,
        public ?Cliente $cliente,
        public string $igvTasa,
        public array $lineas,
        public array $entregas,
        public ?CarbonImmutable $venceEl,
        /** La cotización que se está cobrando: queda como vendida. */
        public ?int $cotizacionId = null,
        /** @var array{codigo: string, porcentaje: string, monto: string, cuenta: string}|null */
        public ?array $detraccion = null,
    ) {}

    /** @param  'bruto'|'total'|'base'|'impuesto'|'icbper'|'descuento'  $campo */
    public function suma(string $campo): Dinero
    {
        return array_reduce($this->lineas, fn (Dinero $suma, LineaVenta $linea): Dinero => $suma->sumar($linea->{$campo}), Dinero::cero());
    }
}
