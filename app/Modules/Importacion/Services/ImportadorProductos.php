<?php

namespace App\Modules\Importacion\Services;

use App\Models\User;
use App\Modules\Catalogo\Actions\GuardarProducto;
use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Http\Requests\GuardarProductoRequest;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\Cantidad;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Solo crea: un producto que ya existe se corrige en su pantalla. */
class ImportadorProductos implements Importador
{
    private const string MOTIVO = 'Carga inicial';

    public function __construct(private readonly GuardarProducto $guardar, private readonly StockService $stock) {}

    public function columnas(): array
    {
        $unidades = UnidadMedida::query()->orderBy('id')->pluck('nombre')->implode(', ');

        return [
            'codigo_interno' => ['titulo' => 'Código interno', 'codigo' => true, 'ayuda' => 'Si lo dejas vacío, el sistema crea uno.', 'ejemplo' => 'ACE-01'],
            'codigos' => ['titulo' => 'Código de barras', 'codigo' => true, 'ayuda' => 'Si tiene varios, sepáralos con comas.', 'ejemplo' => '7750001000012'],
            'nombre' => ['titulo' => 'Nombre', 'obligatoria' => true, 'ayuda' => 'No se puede repetir.', 'ejemplo' => 'Aceite Primor 1 L'],
            'categoria' => ['titulo' => 'Categoría', 'ayuda' => 'Se crea si no existe. Para una subcategoría escribe: Abarrotes > Aceites.', 'ejemplo' => 'Abarrotes > Aceites'],
            'marca' => ['titulo' => 'Marca', 'ayuda' => 'Se crea si no existe.', 'ejemplo' => 'Primor'],
            'unidad' => ['titulo' => 'Unidad', 'ayuda' => "Vacía es Unidad. Puede ser: {$unidades}.", 'ejemplo' => 'Unidad'],
            'igv' => ['titulo' => 'IGV', 'obligatoria' => true, 'ayuda' => 'Gravado, Exonerado, Inafecto o IVAP (arroz pilado). Si tienes dudas, consulta a tu contador.', 'ejemplo' => 'Gravado'],
            'precio' => ['titulo' => 'Precio de venta', 'obligatoria' => true, 'ayuda' => 'El que paga el cliente, con impuestos.', 'ejemplo' => '8.50'],
            'stock' => ['titulo' => 'Stock', 'ayuda' => 'Lo que hay ahora en la sucursal donde estás trabajando.', 'ejemplo' => '24'],
            'costo' => ['titulo' => 'Costo por unidad', 'ayuda' => 'Obligatorio si hay stock. Sin IGV si tus compras te dan crédito fiscal.', 'ejemplo' => '6.20'],
            'stock_minimo' => ['titulo' => 'Stock mínimo', 'ayuda' => 'Desde cuánto quieres que el sistema avise.', 'ejemplo' => '6'],
        ];
    }

    public function revisar(array $filas, User $usuario, Sucursal $sucursal): Revision
    {
        $revision = new Revision;
        $unidades = [];

        foreach (UnidadMedida::query()->get() as $unidad) {
            $unidades[Celda::clave($unidad->nombre)] = $unidades[Celda::clave($unidad->codigo_sunat)] = $unidad;
        }

        $nombres = array_fill_keys(Producto::query()->pluck('nombre')->map(Celda::clave(...))->all(), 'ya existe en el sistema');
        $codigos = array_fill_keys([
            ...Producto::query()->whereNotNull('codigo_interno')->pluck('codigo_interno')->all(),
            ...CodigoBarras::query()->pluck('codigo')->all(),
        ], 'ya pertenece a otro producto');
        $mueveStock = $usuario->can(Permiso::InventarioMover->value);
        $valor = BigDecimal::zero();
        $conStock = 0;

        foreach ($filas as $fila) {
            $unidad = $unidades[Celda::clave($fila->texto('unidad') ?: 'Unidad')] ?? null;
            $stock = $fila->numero('stock') ?: '0';
            $minimo = $fila->numero('stock_minimo') ?: '0';
            $propios = array_values(array_unique(array_filter(array_map(
                fn (string $codigo): string => Str::upper(trim($codigo)),
                explode(',', $fila->texto('codigos')),
            ), filled(...))));
            $interno = Str::upper($fila->texto('codigo_interno')) ?: null;

            if (in_array($interno, $propios, true)) {
                $revision->avisar($fila, "El código interno {$interno} es igual al de barras: el sistema creará otro.");
                $interno = null;
            }

            $datos = [
                'codigo_interno' => $interno,
                'codigos' => $propios,
                'nombre' => $fila->texto('nombre'),
                'categoria' => $this->categoria($fila->texto('categoria')),
                'marca' => $fila->texto('marca') ?: null,
                'unidad_id' => $unidad?->id,
                'tip_afe_igv' => $this->igv($fila->texto('igv')),
                'precio_venta' => $fila->numero('precio'),
                'stock' => $stock,
                'costo' => $fila->numero('costo') === '' ? null : $fila->numero('costo'),
                'stock_minimo' => $minimo,
            ];

            $errores = $this->errores($datos, $fila, $unidad);
            $clave = Celda::clave($datos['nombre']);

            if ($clave !== '' && isset($nombres[$clave])) {
                $errores[] = "El producto \"{$datos['nombre']}\" {$nombres[$clave]}.";
            }

            foreach (array_unique(array_filter([$datos['codigo_interno'], ...$propios])) as $codigo) {
                if (isset($codigos[$codigo])) {
                    $errores[] = "El código {$codigo} {$codigos[$codigo]}.";
                }

                $codigos[$codigo] ??= "está repetido: también está en la fila {$fila->numero}";
            }

            $nombres[$clave] ??= "está repetido: también está en la fila {$fila->numero}";

            if ($errores !== []) {
                $revision->rechazar($fila, $errores);

                continue;
            }

            $hayStock = ! Cantidad::de($stock)->esCero();

            if (! $mueveStock && ($hayStock || ! Cantidad::de($minimo)->esCero())) {
                $revision->rechazar($fila, ['No tienes permiso para registrar stock. Deja vacías esas columnas.']);

                continue;
            }

            if ($hayStock) {
                $conStock++;
                $costo = (string) $datos['costo'];
                $valor = $valor->plus(BigDecimal::of($stock)->multipliedBy($costo));

                if (BigDecimal::of($costo)->isGreaterThanOrEqualTo($datos['precio_venta'])) {
                    $revision->avisar($fila, "{$datos['nombre']}: el costo (S/ {$costo}) no es menor que el precio (S/ {$datos['precio_venta']}).");
                }
            }

            $revision->registros[] = $datos;
        }

        $revision->resumen = [
            ['titulo' => 'Productos nuevos', 'valor' => (string) count($revision->registros)],
            ['titulo' => "Con stock en {$sucursal->nombre}", 'valor' => (string) $conStock],
            ['titulo' => 'Valor del stock al costo', 'valor' => 'S/ '.Dinero::redondear($valor)],
        ];

        return $revision;
    }

    public function guardar(Revision $revision, User $usuario, Sucursal $sucursal): string
    {
        $lineas = [];
        $minimos = [];

        foreach ($revision->registros as $datos) {
            $producto = $this->guardar->ejecutar($usuario, [
                ...array_intersect_key($datos, array_flip(['codigo_interno', 'codigos', 'nombre', 'marca', 'unidad_id', 'tip_afe_igv', 'precio_venta'])),
                'categoria_id' => $this->idDeCategoria($datos['categoria']),
                'afecto_icbper' => false,
                'es_servicio' => false,
                'activo' => true,
                'presentaciones' => [],
            ]);

            if (! Cantidad::de($datos['stock'])->esCero()) {
                $lineas[] = new LineaStock($producto->loadMissing('unidad'), Cantidad::de($datos['stock']), $datos['costo']);
            }

            if (! Cantidad::de($datos['stock_minimo'])->esCero()) {
                $minimos[] = ['producto_id' => $producto->id, 'sucursal_id' => $sucursal->id, 'stock_minimo' => $datos['stock_minimo'], 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($lineas !== []) {
            $this->stock->mover($sucursal, TipoMovimiento::Entrada, $usuario, $lineas, motivo: self::MOTIVO);
        }

        if ($minimos !== []) {
            DB::table('existencias')->upsert($minimos, ['producto_id', 'sucursal_id'], ['stock_minimo', 'updated_at']);
        }

        return count($revision->registros).' productos cargados.';
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<string>
     */
    private function errores(array $datos, Fila $fila, ?UnidadMedida $unidad): array
    {
        $cantidad = ['decimal:0,'.($unidad === null || $unidad->permite_decimales ? 3 : 0), 'min:0', 'max:9999999'];
        $formato = 'usa solo letras, números, puntos y guiones.';

        $errores = Validator::make($datos, [
            'codigo_interno' => ['nullable', 'max:30', GuardarProductoRequest::FORMATO_CODIGO],
            'codigos' => ['array', 'max:20'],
            'codigos.*' => ['max:50', GuardarProductoRequest::FORMATO_CODIGO],
            'nombre' => ['required', 'max:200'],
            'categoria' => ['array', 'max:2'],
            'categoria.*' => ['max:100'],
            'marca' => ['nullable', 'max:100'],
            'precio_venta' => GuardarProductoRequest::PRECIO,
            'stock' => $cantidad,
            'costo' => ['nullable', 'decimal:0,6', 'min:0', 'max:999999'],
            'stock_minimo' => $cantidad,
        ], [
            'codigo_interno.regex' => "Código interno: {$formato}",
            'codigos.*.regex' => "Código de barras: {$formato}",
            'categoria.max' => 'La categoría admite dos niveles como máximo.',
            'decimal' => 'El campo :attribute no es un número o tiene demasiados decimales.',
        ], [
            'codigo_interno' => 'código interno', 'codigos.*' => 'código de barras', 'categoria.*' => 'categoría',
            'precio_venta' => 'precio de venta', 'costo' => 'costo por unidad', 'stock_minimo' => 'stock mínimo',
        ])->errors()->all();

        if ($unidad === null) {
            $errores[] = "La unidad \"{$fila->texto('unidad')}\" no existe. Mira las opciones en la hoja Instrucciones.";
        }

        if ($datos['tip_afe_igv'] === null) {
            $errores[] = 'IGV: escribe Gravado, Exonerado, Inafecto o IVAP.';
        }

        if ($errores === [] && $datos['costo'] === null && ! Cantidad::de($datos['stock'])->esCero()) {
            $errores[] = 'Escribe el costo por unidad: el producto tiene stock.';
        }

        return array_values($errores);
    }

    private function igv(string $texto): ?string
    {
        // Se acepta tanto "Gravado" como la etiqueta completa "Gravado (paga IGV)".
        $palabra = explode(' ', Celda::clave($texto))[0];

        foreach (AfectacionIgv::cases() as $caso) {
            if ($palabra !== '' && explode(' ', Celda::clave($caso->etiqueta()))[0] === $palabra) {
                return $caso->value;
            }
        }

        return null;
    }

    /** @return list<string> De la general a la específica. */
    private function categoria(string $texto): array
    {
        return array_values(array_filter(array_map(trim(...), explode('>', str_replace('›', '>', $texto))), filled(...)));
    }

    /** @param  list<string>  $niveles */
    private function idDeCategoria(array $niveles): ?int
    {
        $padre = null;

        foreach ($niveles as $nombre) {
            // La base compara sin distinguir mayúsculas ni tildes.
            $padre = Categoria::query()->firstOrCreate(['parent_id' => $padre, 'nombre' => $nombre], ['activo' => true])->id;
        }

        return $padre;
    }
}
