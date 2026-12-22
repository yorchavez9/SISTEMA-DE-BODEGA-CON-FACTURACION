<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarMarca;
use App\Modules\Configuracion\Models\Configuracion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarcaController extends Controller
{
    /** Lo que acepta cada imagen. Sin SVG: puede llevar código y se sirve desde este mismo sitio. */
    private const array REGLAS = [
        'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=32,min_height=32,max_width=2000,max_height=2000'],
        'icono' => ['required', 'file', 'mimes:png,ico', 'max:256'],
    ];

    public function index(): Response
    {
        $marca = Configuracion::marca();

        return Inertia::render('configuracion/apariencia', [
            'apariencia' => [
                'nombre' => $marca['nombre'],
                'nombre_predeterminado' => Configuracion::nombrePredeterminado(),
                'logo' => Configuracion::urlMarca('logo'),
                'icono' => Configuracion::urlMarca('icono'),
            ],
        ]);
    }

    public function nombre(Request $request, GestionarMarca $accion): RedirectResponse
    {
        $datos = $request->validate(['nombre' => ['nullable', 'string', 'max:40']]);

        $accion->guardarNombre($request->user(), $datos['nombre'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nombre del sistema guardado.']);

        return back();
    }

    public function subir(Request $request, string $tipo, GestionarMarca $accion): RedirectResponse
    {
        $request->validate(['imagen' => self::REGLAS[$tipo]], [
            'imagen.mimes' => $tipo === 'logo' ? 'El logo debe ser PNG, JPG o WEBP.' : 'El ícono debe ser PNG o ICO.',
            'imagen.dimensions' => 'El logo debe medir entre 32 y 2000 píxeles por lado.',
        ]);

        $accion->guardarImagen($request->user(), $tipo, $request->file('imagen'));
        Inertia::flash('toast', ['type' => 'success', 'message' => $tipo === 'logo' ? 'Logo actualizado.' : 'Ícono de la pestaña actualizado.']);

        return back();
    }

    public function quitar(Request $request, string $tipo, GestionarMarca $accion): RedirectResponse
    {
        $accion->quitarImagen($request->user(), $tipo);
        Inertia::flash('toast', ['type' => 'success', 'message' => $tipo === 'logo' ? 'Se volvió al logo original.' : 'Se volvió al ícono original.']);

        return back();
    }

    /** Pública: el ingreso también la muestra. La dirección cambia con cada subida, así que se puede guardar en caché. */
    public function ver(string $tipo): StreamedResponse
    {
        $ruta = Configuracion::imagenMarca($tipo);

        abort_if($ruta === null || Storage::disk('local')->missing($ruta), 404);

        return Storage::disk('local')->response($ruta, headers: [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
