<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarMarca;
use App\Modules\Configuracion\Models\Configuracion;
use App\Support\ReducirImagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarcaController extends Controller
{
    /** Lado del logo guardado: se ve a 32 píxeles en el menú y más grande en el ingreso. */
    private const int LADO_LOGO = 512;

    /** Lado del ícono de la pestaña: nítido también en pantallas de alta densidad. */
    private const int LADO_ICONO = 128;

    /** Un ICO no se procesa: se guarda tal cual, así que debe venir liviano. */
    private const int KB_MAXIMO_ICO = 256;

    /**
     * Lo que acepta cada imagen. Sin SVG: puede llevar código y se sirve desde este mismo sitio.
     * PNG, JPG y WEBP pueden venir pesados: se reducen y optimizan al guardarlos.
     */
    private const array REGLAS = [
        'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:10240', 'dimensions:min_width=32,min_height=32,max_width=6000,max_height=6000'],
        'icono' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:10240', 'dimensions:min_width=16,min_height=16,max_width=6000,max_height=6000'],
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
            'imagen.mimes' => $tipo === 'logo' ? 'El logo debe ser PNG, JPG o WEBP.' : 'El ícono debe ser PNG, JPG, WEBP o ICO.',
            'imagen.max' => $tipo === 'logo' ? 'El logo puede pesar hasta 10 MB.' : 'El ícono puede pesar hasta 10 MB.',
            'imagen.dimensions' => $tipo === 'logo' ? 'El logo debe medir entre 32 y 6000 píxeles por lado.' : 'El ícono debe medir entre 16 y 6000 píxeles por lado.',
        ]);

        $imagen = $request->file('imagen');

        if ($imagen->guessExtension() === 'ico') {
            if ($imagen->getSize() > self::KB_MAXIMO_ICO * 1024) {
                throw ValidationException::withMessages(['imagen' => 'Un ícono ICO puede pesar hasta 256 KB. Si es más pesado, súbelo en PNG y se optimiza solo.']);
            }

            $accion->guardarImagen($request->user(), $tipo, $imagen);
        } else {
            $reducida = $tipo === 'logo'
                ? ReducirImagen::aPng($imagen, self::LADO_LOGO)
                : ReducirImagen::aPng($imagen, self::LADO_ICONO, cuadrado: true);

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
