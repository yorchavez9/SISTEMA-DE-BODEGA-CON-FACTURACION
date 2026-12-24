<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarMarca;
use App\Modules\Configuracion\Models\Configuracion;
use App\Support\ReducirImagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarcaController extends Controller
{
    /** Lado del logo guardado: se ve a 32 píxeles en el menú y más grande en el ingreso. */
    private const int LADO_LOGO = 512;

    /**
     * Lo que acepta cada imagen. Sin SVG: puede llevar código y se sirve desde este mismo sitio.
     * El logo puede venir pesado: se reduce y optimiza al guardarlo.
     */
    private const array REGLAS = [
        'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:10240', 'dimensions:min_width=32,min_height=32,max_width=6000,max_height=6000'],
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
            'imagen.max' => $tipo === 'logo' ? 'El logo puede pesar hasta 10 MB.' : 'El ícono puede pesar hasta 256 KB.',
            'imagen.dimensions' => 'El logo debe medir entre 32 y 6000 píxeles por lado.',
        ]);

        $imagen = $request->file('imagen');

        if ($tipo !== 'logo') {
            $accion->guardarImagen($request->user(), $tipo, $imagen);
        } else {
            $reducida = ReducirImagen::aPng($imagen, self::LADO_LOGO);

            try {
                $accion->guardarImagen($request->user(), $tipo, $reducida);
            } finally {
                @unlink($reducida->getPathname());
            }
        }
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
