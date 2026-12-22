<?php

namespace App\Modules\Compras\Http\Requests;

use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Compras\Enums\ComprobanteCompra;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Compras\Services\LineaCompra;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\ReglasDePago;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Proveedor;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegistrarCompraRequest extends FormRequest
{
    /** @var list<LineaCompra> */
    private array $lineas = [];

    protected function prepareForValidation(): void
    {
        $sinDocumento = $this->input('tipo_comprobante') === ComprobanteCompra::Ninguno->value;
        $numero = $this->string('numero')->trim()->toString();

        // Con ceros a la izquierda o sin ellos es el mismo documento.
        $this->merge([
            'serie' => $sinDocumento ? null : Str::upper($this->string('serie')->trim()->toString()),
            'numero' => $sinDocumento ? null : (ltrim($numero, '0') ?: $numero),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $conDocumento = Rule::requiredIf($this->input('tipo_comprobante') !== ComprobanteCompra::Ninguno->value);
        $credito = $this->input('condicion') === CondicionPago::Credito->value;

        return [
            'sucursal_id' => ['required', 'integer'],
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('activo', true)],
            'tipo_comprobante' => ['required', Rule::enum(ComprobanteCompra::class)],
            'serie' => ['nullable', $conDocumento, 'string', 'regex:/^[A-Z0-9]{1,20}$/D'],
            'numero' => [
                'nullable', $conDocumento, 'string', 'regex:/^[A-Z0-9]{1,20}$/D',
                Rule::unique('compras')->where(fn ($consulta) => $consulta
                    ->where('proveedor_id', $this->integer('proveedor_id'))
                    ->where('tipo_comprobante', $this->input('tipo_comprobante'))
                    ->where('serie', $this->input('serie'))
                    ->where('vigente', true)),
            ],
            'fecha' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:today'],
            'condicion' => ['required', Rule::enum(CondicionPago::class)],
            'vence_el' => $credito ? ['required', 'date_format:Y-m-d', 'after_or_equal:fecha'] : ['exclude'],
            'igv_tasa' => ['required', Rule::in(config()->array('bodega.igv_tasas'))],
            'importes_con_igv' => ['required', 'boolean'],
            'credito_fiscal' => ['required', 'boolean'],
            'lineas' => ['required', 'array', 'max:200'],
            'lineas.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('es_servicio', false)],
            'lineas.*.presentacion_id' => ['nullable', 'integer'],
            'lineas.*.cantidad' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lineas.*.importe' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'lineas.*.vence_el' => ['nullable', 'date_format:Y-m-d', 'after:fecha', 'before:+30 years'],
            'lineas.*.lote' => ['nullable', 'string', 'max:30'],
            ...$credito ? [] : [...ReglasDePago::reglas($this), 'desde_caja' => ['boolean']],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'numero.unique' => 'Ya registraste este documento de este proveedor.',
            'serie.regex' => 'Usa solo letras y números.',
            'numero.regex' => 'Usa solo letras y números.',
            'fecha.before_or_equal' => 'La fecha no puede ser futura.',
            'vence_el.after_or_equal' => 'El vencimiento no puede ser anterior a la compra.',
            'lineas.required' => 'Agrega al menos un producto.',
            'lineas.*.vence_el.after' => 'Ya estaba vencido al comprarlo: revisa la fecha.',
            'lineas.*.vence_el.before' => 'Revisa la fecha de vencimiento.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validador): void {
            if ($validador->errors()->isNotEmpty()) {
                return;
            }

            $this->comprobarProveedor($validador);
            $this->armarLineas($validador);
        }];
    }

    /** @return array<string, mixed> */
    public function cabecera(Sucursal $sucursal): array
    {
        return [
            ...$this->safe()->only(['proveedor_id', 'tipo_comprobante', 'serie', 'numero', 'fecha', 'condicion', 'vence_el', 'igv_tasa']),
            'importes_con_igv' => $this->boolean('importes_con_igv'),
            'credito_fiscal' => $this->boolean('credito_fiscal') && $this->admiteCreditoFiscal($sucursal),
        ];
    }

    /** @return list<LineaCompra> */
    public function lineas(): array
    {
        return $this->lineas;
    }

    /** @return array{metodo: MetodoPago, referencia: string|null, sesion: SesionCaja|null}|null */
    public function pago(CajaService $cajas, Sucursal $sucursal): ?array
    {
        return $this->input('condicion') === CondicionPago::Credito->value ? null : [
            'metodo' => MetodoPago::query()->findOrFail($this->integer('metodo_pago_id')),
            'referencia' => $this->filled('referencia') ? $this->string('referencia')->toString() : null,
            'sesion' => $this->boolean('desde_caja') ? $cajas->exigir($this->user(), $sucursal) : null,
        ];
    }

    /** Solo la factura da derecho a crédito fiscal, y nunca si la empresa que compra está en el Nuevo RUS. */
    private function admiteCreditoFiscal(Sucursal $sucursal): bool
    {
        return $this->input('tipo_comprobante') === ComprobanteCompra::Factura->value
            && $sucursal->empresa->regimen !== Regimen::NuevoRus;
    }

    private function comprobarProveedor(Validator $validador): void
    {
        $esFactura = $this->input('tipo_comprobante') === ComprobanteCompra::Factura->value;

        if ($esFactura && Proveedor::query()->findOrFail($this->integer('proveedor_id'))->tipo_doc !== TipoDocumento::Ruc) {
            $validador->errors()->add('proveedor_id', 'Para una factura, el proveedor debe tener RUC.');
        }
    }

    private function armarLineas(Validator $validador): void
    {
        $productos = Producto::query()->with(['unidad', 'presentaciones'])
            ->findMany(array_column($this->array('lineas'), 'producto_id'))->keyBy('id');

        foreach ($this->array('lineas') as $indice => $datos) {
            $producto = $productos[(int) $datos['producto_id']];
            $presentacion = filled($datos['presentacion_id'] ?? null)
                ? $producto->presentaciones->firstWhere('id', (int) $datos['presentacion_id'])
                : null;

            if ($presentacion === null && filled($datos['presentacion_id'] ?? null)) {
                $validador->errors()->add("lineas.{$indice}.presentacion_id", 'Esta presentación ya no existe.');

                continue;
            }

            $linea = new LineaCompra(
                $producto,
                $presentacion->nombre ?? $producto->unidad->nombre,
                Cantidad::de((string) $datos['cantidad']),
                $presentacion->factor ?? '1.000',
                Dinero::de((string) $datos['importe']),
                $producto->controla_vencimiento ? ($datos['vence_el'] ?? null) : null,
                $producto->controla_vencimiento && filled($datos['lote'] ?? null) ? mb_strtoupper(trim((string) $datos['lote'])) : null,
            );

            if ($producto->controla_vencimiento && $linea->venceEl === null) {
                $validador->errors()->add("lineas.{$indice}.vence_el", "Indica cuándo vence {$producto->nombre}.");
            }

            try {
                $entera = $linea->unidades()->esEntera();
            } catch (RoundingNecessaryException) {
                $entera = false;
            }

            if (! $entera && ! $producto->unidad->permite_decimales) {
                $validador->errors()->add("lineas.{$indice}.cantidad", 'Este producto se maneja en unidades enteras.');
            }

            $this->lineas[] = $linea;
        }

        if ($validador->errors()->isEmpty() && array_all($this->lineas, fn (LineaCompra $linea): bool => $linea->importe->esCero())) {
            $validador->errors()->add('lineas', 'El total de la compra no puede ser cero.');
        }
    }
}
