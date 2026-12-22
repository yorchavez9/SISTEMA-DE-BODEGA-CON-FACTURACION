<?php

namespace App\Modules\Catalogo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Actions\GuardarImagenProducto;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductoImagenController extends Controller
{
    public function subir(Request $request, Producto $producto, GuardarImagenProducto $accion): RedirectResponse
    {
        $request->validate([
            // Sin SVG: puede llevar código y se sirve desde este mismo sitio.
            'imagen' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
        ], [
            'imagen.mimes' => 'La foto debe ser PNG, JPG o WEBP.',
            'imagen.max' => 'La foto puede pesar hasta 4 MB.',
            'imagen.dimensions' => 'La foto debe medir entre 64 y 4000 píxeles por lado.',
        ]);

        $accion->guardar($producto, $request->file('imagen'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Foto de {$producto->nombre} actualizada."]);

        return back(fallback: route('productos.index'));
    }

    public function quitar(Producto $producto, GuardarImagenProducto $accion): RedirectResponse
    {
        $accion->quitar($producto);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Se quitó la foto de {$producto->nombre}."]);

        return back(fallback: route('productos.index'));
    }

    /** Cualquier usuario con sesión: el punto de venta la muestra. La dirección cambia con cada foto. */
    public function ver(Producto $producto): StreamedResponse
    {
        $ruta = $producto->imagen_path;

        abort_if($ruta === null || Storage::disk('local')->missing($ruta), 404);

        return Storage::disk('local')->response($ruta, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
