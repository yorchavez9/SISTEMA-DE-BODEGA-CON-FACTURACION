<?php

namespace App\Modules\Catalogo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Enums\FormatoEtiqueta;
use App\Modules\Catalogo\Models\Presentacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Services\PreciosSucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Support\Code128;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EtiquetaController extends Controller
{
    private const int MAXIMO = 1000;

    /** Margen a cada lado de la etiqueta, en mm. */
    private const float MARGEN = 2.0;

    /** De más ancho a más angosto: 4, 3 y 2 puntos en una térmica de 203 ppp. */
    private const array MODULOS = [0.5, 0.375, 0.25];

    /**
     * Con JSON solo revisa (para avisar antes de imprimir); sin JSON, imprime.
     */
    public function __invoke(Request $request, SucursalActiva $activa): View|JsonResponse
    {
        $datos = $request->validate([
            'lineas' => ['required', 'string', 'max:2000', 'regex:/^\d+(-\d+)?x\d+(,\d+(-\d+)?x\d+)*$/'],
            'formato' => ['required', Rule::enum(FormatoEtiqueta::class)],
            'precio' => ['boolean'],
        ], ['lineas.required' => 'Agrega al menos un producto.']);

        $formato = FormatoEtiqueta::from($datos['formato']);
        $conPrecio = $request->boolean('precio');
        // El precio impreso es el de la sucursal donde se está trabajando.
        $etiquetas = $this->etiquetas($datos['lineas'], $formato, $activa->obtener($request->user())?->id);

        if ($request->wantsJson()) {
            return response()->json(['etiquetas' => count($etiquetas)]);
        }

        return view('catalogo.etiquetas', [
            'etiquetas' => $etiquetas,
            'formato' => $formato,
            'conPrecio' => $conPrecio,
            'altoBarras' => $formato->altoBarras($conPrecio),
        ]);
    }

    /** @return list<array{nombre: string, detalle: string|null, precio: string, codigo: string, modulo: float}> */
    private function etiquetas(string $texto, FormatoEtiqueta $formato, ?int $sucursalId): array
    {
        $pedidas = array_map(function (string $linea): array {
            // La validación ya exigió esta forma; sin ella no se llega aquí.
            if (preg_match('/^(\d+)(?:-(\d+))?x(\d+)$/', $linea, $partes) !== 1) {
                $this->rechazar('Hay una línea de etiquetas mal escrita.');
            }

            return ['producto' => (int) $partes[1], 'presentacion' => $partes[2] === '' ? null : (int) $partes[2], 'cantidad' => (int) $partes[3]];
        }, explode(',', $texto));

        $total = array_sum(array_column($pedidas, 'cantidad'));

        if ($total < 1 || $total > self::MAXIMO) {
            $this->rechazar('Se imprimen de 1 a '.self::MAXIMO.' etiquetas a la vez.');
        }

        $productos = Producto::query()
            ->with(['presentaciones', 'codigos'])
            ->whereKey(array_column($pedidas, 'producto'))
            ->where('es_servicio', false)
            ->get()->keyBy('id');

        if ($sucursalId !== null) {
            PreciosSucursal::aplicar($productos, $sucursalId);
        }

        $ancho = $formato->ancho() - 2 * self::MARGEN;
        $etiquetas = [];

        foreach ($pedidas as $pedida) {
            $producto = $productos->get($pedida['producto']) ?? $this->rechazar('Uno de los productos ya no existe o es un servicio.');
            $presentacion = $pedida['presentacion'] === null ? null
                : ($producto->presentaciones->firstWhere('id', $pedida['presentacion']) ?? $this->rechazar("Esa presentación ya no es de {$producto->nombre}."));
            $etiqueta = $this->etiqueta($producto, $presentacion);

            try {
                $modulos = Code128::modulos($etiqueta['codigo']);
            } catch (InvalidArgumentException) {
                $this->rechazar("El código {$etiqueta['codigo']} de {$producto->nombre} tiene tildes o signos que no van en un código de barras.");
            }

            $modulo = collect(self::MODULOS)->first(fn (float $mm): bool => $modulos * $mm <= $ancho)
                ?? $this->rechazar("El código {$etiqueta['codigo']} de {$producto->nombre} es muy largo para {$formato->etiqueta()}. Elige una etiqueta más ancha.");

            array_push($etiquetas, ...array_fill(0, $pedida['cantidad'], [...$etiqueta, 'modulo' => $modulo]));
        }

        return $etiquetas;
    }

    /** @return array{nombre: string, detalle: string|null, precio: string, codigo: string} */
    private function etiqueta(Producto $producto, ?Presentacion $presentacion): array
    {
        if ($presentacion !== null) {
            $codigo = $producto->codigos->firstWhere('presentacion_id', $presentacion->id)->codigo
                ?? $this->rechazar("{$presentacion->nombre} de {$producto->nombre} no tiene código de barras propio. Regístralo en el producto para poder etiquetarla.");

            return ['nombre' => $producto->nombre, 'detalle' => $presentacion->nombre, 'precio' => $presentacion->precio_venta, 'codigo' => $codigo];
        }

        // El de fábrica si lo tiene; si no, el interno, que el punto de venta también reconoce.
        $codigo = $producto->codigos->firstWhere('presentacion_id', null)->codigo ?? $producto->codigo_interno;

        return ['nombre' => $producto->nombre, 'detalle' => null, 'precio' => $producto->precio_venta, 'codigo' => (string) $codigo];
    }

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['lineas' => $mensaje]);
    }
}
