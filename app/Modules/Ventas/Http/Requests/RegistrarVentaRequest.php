<?php

namespace App\Modules\Ventas\Http\Requests;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Services\ArmarLineas;
use App\Modules\Ventas\Services\DatosVenta;
use App\Modules\Ventas\Services\LineaVenta;
use App\Modules\Ventas\Support\Detraccion;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarVentaRequest extends FormRequest
{
    public const string AVISO_IVAP = 'SUNAT pide el arroz pilado (IVAP) en un comprobante aparte: cóbralo en otra venta, o emite una nota de venta.';

    /**
     * SUNAT rechaza (código 2644) un comprobante con IVAP que lleve otros
     * productos. En el Nuevo RUS no hay IVAP: todo va inafecto.
     *
     * @param  list<LineaVenta>  $lineas
     */
    public static function mezclaIvap(array $lineas, string $igvTasa): bool
    {
        if (BigDecimal::of($igvTasa)->isZero()) {
            return false;
        }

        $ivap = array_filter($lineas, fn (LineaVenta $linea): bool => $linea->producto->tip_afe_igv === AfectacionIgv::Ivap);

        return $ivap !== [] && count($ivap) < count($lineas);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'sucursal_id' => ['required', 'integer'],
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->where('activo', true)],
            'tipo_documento' => ['required', Rule::enum(DocumentoVenta::class)],
            'modo_envio' => ['nullable', 'required_if:tipo_documento,'.DocumentoVenta::Boleta->value, Rule::enum(ModoEnvioBoletas::class)],
            'credito' => ['required', 'boolean'],
            'vence_el' => ['nullable', 'required_if_accepted:credito', 'date_format:Y-m-d', 'after_or_equal:today'],
            // Lo que vio el cajero. No se usa para cobrar: solo detecta precios cambiados.
            'total' => ['required', 'decimal:0,2'],
            'cotizacion_id' => ['nullable', 'integer'],
            'lineas' => ['required', 'array', 'list', 'max:200'],
            'lineas.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)],
            'lineas.*.presentacion_id' => ['nullable', 'integer'],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lineas.*.descuento' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'pagos' => ['present', 'array', 'list', 'max:10'],
            'pagos.*.metodo_pago_id' => ['required', 'integer', 'distinct', Rule::exists('metodos_pago', 'id')->where('activo', true)],
            'pagos.*.monto' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lineas.required' => 'Agrega al menos un producto.',
            'lineas.*.producto_id.exists' => 'Un producto del carrito ya no está a la venta. Quítalo para continuar.',
            'pagos.*.metodo_pago_id.distinct' => 'Usa cada método de pago una sola vez.',
        ];
    }

    /**
     * Aplica las reglas del negocio y toma los precios de la base de datos. El
     * régimen y el IGV son los de la empresa de la sucursal donde se vende.
     */
    public function datos(Sucursal $sucursal): DatosVenta
    {
        $empresa = $sucursal->empresa;

        if ($empresa->regimen === null) {
            throw new OperacionDeVentaInvalida("Falta elegir el régimen tributario de {$empresa->nombre()} en Configuración, Empresas.");
        }

        $documento = DocumentoVenta::from($this->string('tipo_documento')->toString());
        $cliente = $this->filled('cliente_id') ? Cliente::query()->findOrFail($this->integer('cliente_id')) : null;
        $datos = new DatosVenta(
            uuid: $this->string('uuid')->lower()->toString(),
            documento: $documento,
            modoEnvio: $documento === DocumentoVenta::Boleta ? $this->enum('modo_envio', ModoEnvioBoletas::class) : null,
            cliente: $cliente,
            igvTasa: $empresa->igv_tasa,
            lineas: $this->lineas($empresa->igv_tasa, $sucursal->id),
            entregas: $this->entregas(),
            venceEl: $this->boolean('credito') ? CarbonImmutable::parse($this->string('vence_el')->toString()) : null,
            cotizacionId: $this->filled('cotizacion_id') ? $this->integer('cotizacion_id') : null,
        );
        $total = $datos->suma('total');

        if ($total->esCero()) {
            throw new OperacionDeVentaInvalida('El total de la venta no puede ser cero.');
        }

        if (! $total->esIgualA(Dinero::de($this->string('total')->toString()))) {
            throw new OperacionDeVentaInvalida("Los precios cambiaron: el total ahora es S/ {$total}. Revisa el carrito antes de cobrar.");
        }

        $this->comprobarDocumento($documento, $empresa->regimen, $cliente, $total);

        if ($documento !== DocumentoVenta::Nota && self::mezclaIvap($datos->lineas, $empresa->igv_tasa)) {
            throw new OperacionDeVentaInvalida(self::AVISO_IVAP);
        }
        $detraccion = Detraccion::calcular($documento, $empresa, $datos->lineas, $total);

        if ($detraccion === null) {
            return $datos;
        }

        $datos = new DatosVenta(...[...get_object_vars($datos), 'detraccion' => $detraccion]);

        return $datos;
    }

    private function comprobarDocumento(DocumentoVenta $documento, Regimen $regimen, ?Cliente $cliente, Dinero $total): void
    {
        if ($documento === DocumentoVenta::Factura) {
            if ($regimen === Regimen::NuevoRus) {
                throw new OperacionDeVentaInvalida('En el Nuevo RUS no se emiten facturas.');
            }

            if ($cliente?->tipo_doc !== TipoDocumento::Ruc) {
                throw new OperacionDeVentaInvalida('Para una factura, elige un cliente con RUC.');
            }
        }

        // SUNAT rechaza las cuotas que vencen el mismo día de la emisión.
        if ($documento !== DocumentoVenta::Nota && $this->boolean('credito') && ! CarbonImmutable::parse($this->string('vence_el')->toString())->isAfter(today())) {
            throw new OperacionDeVentaInvalida('Con boleta o factura, el fiado debe vencer desde mañana.');
        }

        $limite = config()->string('bodega.boleta_sin_documento');

        if ($documento === DocumentoVenta::Boleta && $cliente?->num_doc === null && ! Dinero::de($limite)->esMayorQue($total)) {
            throw new OperacionDeVentaInvalida("Una boleta desde S/ {$limite} necesita un cliente con documento.");
        }
    }

    /** @return list<array{metodo: MetodoPago, recibido: Dinero, referencia: string|null}> */
    private function entregas(): array
    {
        $metodos = MetodoPago::query()->findMany(array_column($this->array('pagos'), 'metodo_pago_id'))->keyBy('id');

        return array_values(array_map(function (array $pago) use ($metodos): array {
            $metodo = $metodos[(int) $pago['metodo_pago_id']];

            if ($metodo->requiere_referencia && blank($pago['referencia'] ?? null)) {
                throw new OperacionDeVentaInvalida("Escribe el número de operación de {$metodo->nombre}.");
            }

            return ['metodo' => $metodo, 'recibido' => Dinero::de((string) $pago['monto']), 'referencia' => $pago['referencia'] ?? null];
        }, $this->array('pagos')));
    }

    /** @return list<LineaVenta> */
    private function lineas(string $igvTasa, int $sucursalId): array
    {
        /** @var list<array{producto_id: int|string, presentacion_id?: int|string|null, cantidad: int|float|string, descuento: int|float|string}> $lineas */
        $lineas = $this->array('lineas');

        return ArmarLineas::desde($lineas, $igvTasa, $this->user(), $sucursalId);
    }
}
