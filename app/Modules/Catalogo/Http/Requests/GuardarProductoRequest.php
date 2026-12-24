<?php

namespace App\Modules\Catalogo\Http\Requests;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Ventas\Support\Detraccion;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuardarProductoRequest extends FormRequest
{
    public const string FORMATO_CODIGO = 'regex:/^[A-Za-z0-9.\-]+$/D';

    public const int ESCALAS = 4;

    public const array PRECIO = ['required', 'decimal:0,2', 'min:0.01', 'max:999999.99'];

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo_interno'))) {
            $this->merge(['codigo_interno' => Str::upper($this->input('codigo_interno'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'codigo_interno' => ['nullable', 'string', 'max:30', self::FORMATO_CODIGO, Rule::unique('productos')->ignore($this->producto())],
            'nombre' => ['required', 'string', 'max:200'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
            'marca' => ['nullable', 'string', 'max:100'],
            'unidad_id' => ['required', 'integer', Rule::exists('unidades_medida', 'id')],
            'tip_afe_igv' => ['required', Rule::enum(AfectacionIgv::class)],
            'afecto_icbper' => ['required', 'boolean'],
            'detraccion_codigo' => ['nullable', 'string', Rule::in(array_keys(Detraccion::CATALOGO))],
            'detraccion_porcentaje' => ['nullable', 'required_with:detraccion_codigo', 'decimal:0,2', 'gt:0', 'max:100'],
            'precio_venta' => self::PRECIO,
            'es_servicio' => ['required', 'boolean'],
            'controla_vencimiento' => ['sometimes', 'boolean'],
            'activo' => ['required', 'boolean'],
            'codigos' => ['present', 'array', 'max:20'],
            'codigos.*' => ['required', 'string', 'max:50', self::FORMATO_CODIGO],
            'presentaciones' => ['present', 'array', 'max:10'],
            'presentaciones.*.id' => ['nullable', 'integer', Rule::exists('producto_presentaciones', 'id')->where('producto_id', $this->idPropio())],
            'presentaciones.*.nombre' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'presentaciones.*.unidad_id' => ['required', 'integer', Rule::exists('unidades_medida', 'id')],
            'presentaciones.*.factor' => ['required', 'decimal:0,3', 'gt:0', 'max:99999'],
            'presentaciones.*.precio_venta' => self::PRECIO,
            'presentaciones.*.codigo' => ['nullable', 'string', 'max:50', self::FORMATO_CODIGO],
            'escalas' => ['sometimes', 'array', 'list', 'max:'.self::ESCALAS],
            'escalas.*.desde' => ['required', 'decimal:0,3', 'gt:1', 'max:99999', 'distinct'],
            'escalas.*.precio' => self::PRECIO,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $formato = 'Usa solo letras, números, puntos y guiones.';

        return [
            'tip_afe_igv.required' => 'Elige el tratamiento del IGV.',
            'detraccion_porcentaje.required_with' => 'Escribe el porcentaje de la detracción.',
            'codigo_interno.regex' => $formato,
            'codigos.*.regex' => $formato,
            'presentaciones.*.codigo.regex' => $formato,
            'presentaciones.*.nombre.distinct' => 'Hay dos presentaciones con este nombre.',
            'escalas.max' => 'Usa como máximo '.self::ESCALAS.' precios por cantidad.',
            'escalas.*.desde.gt' => 'Desde 2 en adelante: con 1 rige el precio normal.',
            'escalas.*.desde.distinct' => 'Hay dos precios para la misma cantidad.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validador): void {
            if ($validador->errors()->isNotEmpty()) {
                return;
            }

            $this->comprobarCodigos($validador);
            $this->comprobarFactores($validador);
            $this->comprobarEscalas($validador);
        }];
    }

    private function producto(): ?Producto
    {
        $producto = $this->route('producto');

        return $producto instanceof Producto ? $producto : null;
    }

    private function idPropio(): int
    {
        return $this->producto()->id ?? 0;
    }

    /** Un código leído en caja debe llevar a un solo producto. */
    private function comprobarCodigos(Validator $validador): void
    {
        $codigos = [];

        if (filled($this->input('codigo_interno'))) {
            $codigos['codigo_interno'] = $this->string('codigo_interno')->toString();
        }

        foreach ($this->array('codigos') as $indice => $codigo) {
            $codigos["codigos.{$indice}"] = Str::upper((string) $codigo);
        }

        foreach ($this->array('presentaciones') as $indice => $presentacion) {
            if (filled($presentacion['codigo'] ?? null)) {
                $codigos["presentaciones.{$indice}.codigo"] = Str::upper((string) $presentacion['codigo']);
            }
        }

        foreach ($codigos as $campo => $codigo) {
            if (count(array_keys($codigos, $codigo, true)) > 1) {
                $validador->errors()->add($campo, 'Este código está repetido.');
            } elseif ($this->esDeOtroProducto($codigo)) {
                $validador->errors()->add($campo, 'Este código ya pertenece a otro producto.');
            }
        }
    }

    private function esDeOtroProducto(string $codigo): bool
    {
        return CodigoBarras::query()->where('codigo', $codigo)->where('producto_id', '!=', $this->idPropio())->exists()
            || Producto::query()->where('codigo_interno', $codigo)->whereKeyNot($this->idPropio())->exists();
    }

    /**
     * Más cantidad, menos precio: cada tramo más barato que el anterior y que
     * el precio normal. Si no, el cliente pagaría más por llevar más.
     */
    private function comprobarEscalas(Validator $validador): void
    {
        $escalas = collect($this->array('escalas'))->map(fn (array $escala, int $indice): array => [...$escala, 'indice' => $indice])
            ->sortBy(fn (array $escala): float => (float) $escala['desde'])->values();
        $decimales = UnidadMedida::query()->findOrFail($this->integer('unidad_id'))->permite_decimales;
        $anterior = Dinero::de($this->string('precio_venta')->toString());

        foreach ($escalas as $escala) {
            if (! $decimales && ! Cantidad::de((string) $escala['desde'])->esEntera()) {
                $validador->errors()->add("escalas.{$escala['indice']}.desde", 'La unidad del producto no admite decimales.');
            }

            $precio = Dinero::de((string) $escala['precio']);

            if (! $anterior->esMayorQue($precio)) {
                $validador->errors()->add("escalas.{$escala['indice']}.precio", "Debe ser menor que S/ {$anterior}, el precio con menos cantidad.");
            }

            $anterior = $precio;
        }
    }

    private function comprobarFactores(Validator $validador): void
    {
        if (UnidadMedida::query()->findOrFail($this->integer('unidad_id'))->permite_decimales) {
            return;
        }

        foreach ($this->array('presentaciones') as $indice => $presentacion) {
            if (preg_match('/\.\d*[1-9]/', (string) $presentacion['factor']) === 1) {
                $validador->errors()->add("presentaciones.{$indice}.factor", 'La unidad del producto no admite decimales.');
            }
        }
    }
}
