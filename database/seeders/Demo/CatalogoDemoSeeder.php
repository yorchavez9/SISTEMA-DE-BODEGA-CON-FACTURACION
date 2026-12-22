<?php

namespace Database\Seeders\Demo;

use App\Modules\Catalogo\Actions\GuardarProducto;
use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Marca;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use Illuminate\Database\Seeder;

/**
 * Catálogo de una bodega para probar ventas: categorías con subcategorías,
 * marcas y productos con códigos de barras, presentaciones y precios por
 * cantidad. Pasa por la misma acción que el formulario de productos.
 * Se puede correr de nuevo: lo que ya existe (por nombre) no se repite.
 */
class CatalogoDemoSeeder extends Seeder
{
    /** Categoría principal => subcategorías. */
    private const array CATEGORIAS = [
        'Abarrotes' => ['Arroz y menestras', 'Aceites', 'Azúcar y endulzantes', 'Fideos y pastas', 'Conservas', 'Condimentos y salsas'],
        'Bebidas' => ['Gaseosas', 'Aguas', 'Jugos y néctares'],
        'Lácteos y huevos' => ['Leches', 'Yogures', 'Quesos y mantequillas', 'Huevos'],
        'Panadería y galletas' => ['Pan', 'Galletas'],
        'Snacks y golosinas' => ['Snacks', 'Chocolates y caramelos'],
        'Embutidos' => [],
        'Frutas y verduras' => [],
        'Limpieza' => ['Detergentes', 'Lavavajillas', 'Papel higiénico'],
        'Cuidado personal' => ['Jabones', 'Shampoo', 'Higiene bucal'],
        'Bazar' => [],
    ];

    /**
     * nombre, subcategoría, marca, unidad SUNAT, IGV, precio (con impuestos),
     * vence, presentaciones [nombre, unidad, factor, precio], escalas [desde, precio], ICBPER.
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string, 4: AfectacionIgv, 5: string, 6?: bool, 7?: list<array{0: string, 1: string, 2: string, 3: string}>, 8?: list<array{0: string, 1: string}>, 9?: bool}>
     */
    private const array PRODUCTOS = [
        // Abarrotes
        ['Arroz extra Costeño 750 g', 'Arroz y menestras', 'Costeño', 'NIU', AfectacionIgv::Ivap, '4.20', false, [['Paquete x 10', 'PK', '10', '40.00']]],
        ['Arroz superior a granel', 'Arroz y menestras', null, 'KGM', AfectacionIgv::Ivap, '4.30', false, [], [['5', '4.10']]],
        ['Lenteja bebé Costeño 500 g', 'Arroz y menestras', 'Costeño', 'NIU', AfectacionIgv::Gravado, '5.90'],
        ['Frejol canario a granel', 'Arroz y menestras', null, 'KGM', AfectacionIgv::Gravado, '9.50'],
        ['Aceite vegetal Primor 900 ml', 'Aceites', 'Primor', 'NIU', AfectacionIgv::Gravado, '10.90', false, [['Caja x 12', 'BX', '12', '126.00']]],
        ['Aceite vegetal Cocinero 1 L', 'Aceites', 'Cocinero', 'NIU', AfectacionIgv::Gravado, '9.80'],
        ['Azúcar rubia a granel', 'Azúcar y endulzantes', null, 'KGM', AfectacionIgv::Gravado, '4.20', false, [], [['5', '4.00']]],
        ['Azúcar blanca Cartavio 1 kg', 'Azúcar y endulzantes', 'Cartavio', 'NIU', AfectacionIgv::Gravado, '5.40'],
        ['Fideo spaghetti Don Vittorio 450 g', 'Fideos y pastas', 'Don Vittorio', 'NIU', AfectacionIgv::Gravado, '3.80', false, [['Paquete x 20', 'PK', '20', '72.00']]],
        ['Fideo tallarín Molitalia 500 g', 'Fideos y pastas', 'Molitalia', 'NIU', AfectacionIgv::Gravado, '3.50'],
        ['Atún en trozos Florida 140 g', 'Conservas', 'Florida', 'CA', AfectacionIgv::Gravado, '6.50', false, [['Paquete x 6', 'PK', '6', '37.50']]],
        ['Filete de caballa Campomar 170 g', 'Conservas', 'Campomar', 'CA', AfectacionIgv::Gravado, '4.90'],
        ['Mayonesa Alacena 100 g', 'Condimentos y salsas', 'Alacena', 'NIU', AfectacionIgv::Gravado, '3.20'],
        ['Sillao Kikko 150 ml', 'Condimentos y salsas', 'Kikko', 'BO', AfectacionIgv::Gravado, '2.50'],
        ['Sal de mesa Emsal 1 kg', 'Condimentos y salsas', 'Emsal', 'NIU', AfectacionIgv::Gravado, '1.80'],
        // Bebidas
        ['Gaseosa Inca Kola 500 ml', 'Gaseosas', 'Inca Kola', 'BO', AfectacionIgv::Gravado, '2.50', false, [['Paquete x 12', 'PK', '12', '27.00']], [['6', '2.30']]],
        ['Gaseosa Coca-Cola 500 ml', 'Gaseosas', 'Coca-Cola', 'BO', AfectacionIgv::Gravado, '2.50', false, [['Paquete x 12', 'PK', '12', '27.00']], [['6', '2.30']]],
        ['Gaseosa Inca Kola 1.5 L', 'Gaseosas', 'Inca Kola', 'BO', AfectacionIgv::Gravado, '6.50', false, [['Paquete x 6', 'PK', '6', '36.00']]],
        ['Agua San Luis sin gas 625 ml', 'Aguas', 'San Luis', 'BO', AfectacionIgv::Gravado, '1.50', false, [['Paquete x 15', 'PK', '15', '19.50']]],
        ['Agua Cielo sin gas 2.5 L', 'Aguas', 'Cielo', 'BO', AfectacionIgv::Gravado, '3.50'],
        ['Néctar de durazno Frugos 1 L', 'Jugos y néctares', 'Frugos', 'NIU', AfectacionIgv::Gravado, '4.80', true],
        // Lácteos y huevos
        ['Leche evaporada Gloria 400 g', 'Leches', 'Gloria', 'CA', AfectacionIgv::Gravado, '4.20', true, [['Paquete x 6', 'PK', '6', '24.60'], ['Caja x 48', 'BX', '48', '192.00']], [['6', '4.10']]],
        ['Leche evaporada Laive 400 g', 'Leches', 'Laive', 'CA', AfectacionIgv::Gravado, '4.00', true],
        ['Yogurt de fresa Gloria 1 kg', 'Yogures', 'Gloria', 'NIU', AfectacionIgv::Gravado, '7.90', true],
        ['Mantequilla Laive con sal 200 g', 'Quesos y mantequillas', 'Laive', 'NIU', AfectacionIgv::Gravado, '9.50', true],
        ['Queso fresco a granel', 'Quesos y mantequillas', null, 'KGM', AfectacionIgv::Gravado, '22.00', true],
        ['Huevo rosado', 'Huevos', null, 'NIU', AfectacionIgv::Exonerado, '0.60', true, [['Docena', 'DZN', '12', '6.80'], ['Jaba x 30', 'BX', '30', '16.50']]],
        // Panadería y galletas
        ['Pan francés', 'Pan', null, 'NIU', AfectacionIgv::Gravado, '0.30', true, [], [['10', '0.25']]],
        ['Pan de molde Bimbo grande', 'Pan', 'Bimbo', 'NIU', AfectacionIgv::Gravado, '9.20', true],
        ['Galleta Soda Field 34 g', 'Galletas', 'Field', 'NIU', AfectacionIgv::Gravado, '0.70', false, [['Paquete x 6', 'PK', '6', '3.90']]],
        ['Galleta Casino de menta 43 g', 'Galletas', 'Casino', 'NIU', AfectacionIgv::Gravado, '1.00', false, [['Paquete x 6', 'PK', '6', '5.50']]],
        ['Galleta Oreo 36 g', 'Galletas', 'Oreo', 'NIU', AfectacionIgv::Gravado, '1.20'],
        // Snacks y golosinas
        ['Papas Lay\'s clásicas 42 g', 'Snacks', 'Lay\'s', 'NIU', AfectacionIgv::Gravado, '2.00'],
        ['Chifles Inka Chips 80 g', 'Snacks', 'Inka Chips', 'NIU', AfectacionIgv::Gravado, '3.50'],
        ['Chocolate Sublime 30 g', 'Chocolates y caramelos', 'Sublime', 'NIU', AfectacionIgv::Gravado, '1.80', false, [['Caja x 24', 'BX', '24', '39.00']]],
        ['Chocolate Triángulo D\'Onofrio 30 g', 'Chocolates y caramelos', 'D\'Onofrio', 'NIU', AfectacionIgv::Gravado, '2.00'],
        // Embutidos
        ['Hot dog Otto Kunz 250 g', 'Embutidos', 'Otto Kunz', 'NIU', AfectacionIgv::Gravado, '7.50', true],
        ['Jamonada San Fernando a granel', 'Embutidos', 'San Fernando', 'KGM', AfectacionIgv::Gravado, '18.90', true],
        // Frutas y verduras
        ['Papa amarilla', 'Frutas y verduras', null, 'KGM', AfectacionIgv::Exonerado, '4.50'],
        ['Cebolla roja', 'Frutas y verduras', null, 'KGM', AfectacionIgv::Exonerado, '3.20'],
        ['Plátano de seda', 'Frutas y verduras', null, 'NIU', AfectacionIgv::Exonerado, '0.50', false, [], [['12', '0.40']]],
        ['Limón', 'Frutas y verduras', null, 'KGM', AfectacionIgv::Exonerado, '6.00'],
        // Limpieza
        ['Detergente Bolívar 750 g', 'Detergentes', 'Bolívar', 'BG', AfectacionIgv::Gravado, '11.50'],
        ['Detergente Opal 350 g', 'Detergentes', 'Opal', 'BG', AfectacionIgv::Gravado, '4.50'],
        ['Lavavajilla Sapolio limón 450 g', 'Lavavajillas', 'Sapolio', 'NIU', AfectacionIgv::Gravado, '4.20'],
        ['Papel higiénico Elite doble hoja x4', 'Papel higiénico', 'Elite', 'PK', AfectacionIgv::Gravado, '6.90'],
        ['Lejía Clorox 1 L', 'Detergentes', 'Clorox', 'BO', AfectacionIgv::Gravado, '4.50'],
        // Cuidado personal
        ['Jabón Protex avena 110 g', 'Jabones', 'Protex', 'NIU', AfectacionIgv::Gravado, '3.90', false, [['Paquete x 3', 'PK', '3', '10.90']]],
        ['Shampoo Head & Shoulders 375 ml', 'Shampoo', 'Head & Shoulders', 'BO', AfectacionIgv::Gravado, '19.90'],
        ['Pasta dental Colgate triple acción 75 ml', 'Higiene bucal', 'Colgate', 'NIU', AfectacionIgv::Gravado, '5.50'],
        // Bazar
        ['Bolsa plástica mediana', 'Bazar', null, 'NIU', AfectacionIgv::Gravado, '0.60', false, [], [], true],
    ];

    public function run(GuardarProducto $guardar): void
    {
        $actor = ActorDemo::obtener();
        $categorias = $this->categorias();
        $unidades = UnidadMedida::query()->pluck('id', 'codigo_sunat');
        $creados = 0;

        foreach (self::PRODUCTOS as $indice => $fila) {
            [$nombre, $categoria, $marca, $unidad, $igv, $precio] = $fila;

            if (Producto::query()->where('nombre', $nombre)->exists()) {
                continue;
            }

            $codigo = self::codigoDeBarras($indice + 1);
            $guardar->ejecutar($actor, [
                'codigo_interno' => null,
                'nombre' => $nombre,
                'categoria_id' => $categorias[$categoria],
                'marca' => $marca,
                'unidad_id' => $unidades[$unidad],
                'tip_afe_igv' => $igv,
                'afecto_icbper' => $fila[9] ?? false,
                'precio_venta' => $precio,
                'es_servicio' => false,
                'controla_vencimiento' => $fila[6] ?? false,
                'activo' => true,
                // Los de granel se pesan: no llevan código de barras.
                'codigos' => $unidad === 'KGM' ? [] : [$codigo],
                'presentaciones' => array_map(fn (array $presentacion, int $orden): array => [
                    'id' => null,
                    'nombre' => $presentacion[0],
                    'unidad_id' => $unidades[$presentacion[1]],
                    'factor' => $presentacion[2],
                    'precio_venta' => $presentacion[3],
                    'codigo' => self::codigoDeBarras(1000 + ($indice + 1) * 10 + $orden),
                ], $fila[7] ?? [], array_keys($fila[7] ?? [])),
                'escalas' => array_map(fn (array $escala): array => ['desde' => $escala[0], 'precio' => $escala[1]], $fila[8] ?? []),
            ]);
            $creados++;
        }

        $this->command->info("Catálogo: {$creados} productos nuevos, ".count(self::PRODUCTOS).' en la lista.');
    }

    /** @return array<string, int> Nombre de la subcategoría (o principal sin hijas) => id. */
    private function categorias(): array
    {
        $ids = [];

        foreach (self::CATEGORIAS as $principal => $hijas) {
            $padre = Categoria::query()->firstOrCreate(['nombre' => $principal, 'parent_id' => null], ['activo' => true]);
            $ids[$principal] = $padre->id;

            foreach ($hijas as $hija) {
                $ids[$hija] = Categoria::query()->firstOrCreate(['nombre' => $hija, 'parent_id' => $padre->id], ['activo' => true])->id;
            }
        }

        foreach (array_unique(array_filter(array_column(self::PRODUCTOS, 2))) as $marca) {
            Marca::query()->firstOrCreate(['nombre' => $marca]);
        }

        return $ids;
    }

    /**
     * EAN-13 con prefijo 20, reservado para uso interno de la tienda: no choca
     * con los códigos reales de los fabricantes.
     */
    public static function codigoDeBarras(int $numero): string
    {
        $base = '20'.str_pad((string) $numero, 10, '0', STR_PAD_LEFT);
        $suma = 0;

        foreach (str_split($base) as $posicion => $digito) {
            $suma += (int) $digito * ($posicion % 2 === 0 ? 1 : 3);
        }

        return $base.((10 - $suma % 10) % 10);
    }
}
