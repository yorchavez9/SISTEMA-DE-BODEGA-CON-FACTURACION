<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarSerie;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Actions\ImportarSeries;
use App\Modules\Facturacion\Actions\SincronizarSeries;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Series de comprobantes de cada empresa, en sus sucursales. */
class SerieController extends Controller
{
    public function store(Request $request, Empresa $empresa, GestionarSerie $accion): RedirectResponse
    {
        $accion->guardar($request->user(), new Serie, $this->validar($request, $empresa, new Serie));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Serie creada. Sincronízala para que la API la conozca.']);

        return back();
    }

    public function update(Request $request, Serie $serie, GestionarSerie $accion): RedirectResponse
    {
        $sincronizada = $accion->guardar($request->user(), $serie, $this->validar($request, $serie->sucursal->empresa, $serie));

        Inertia::flash('toast', ['type' => 'success', 'message' => $sincronizada ? 'Serie guardada aquí y en la API.' : 'Serie guardada. Sincronízala para que la API la conozca.']);

        return back();
    }

    public function destroy(Request $request, Serie $serie, GestionarSerie $accion): RedirectResponse
    {
        $accion->eliminar($request->user(), $serie);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Serie {$serie->serie} eliminada."]);

        return back();
    }

    public function sincronizar(Request $request, Empresa $empresa, SincronizarSeries $accion): RedirectResponse
    {
        $cantidad = $accion->ejecutar($request->user(), $empresa);

        Inertia::flash('toast', ['type' => 'success', 'message' => $cantidad === 1 ? 'La API ya conoce la serie.' : "La API ya conoce las {$cantidad} series."]);

        return back();
    }

    /** Crea aquí las series que la API ya tiene. */
    public function importar(Request $request, Empresa $empresa, ImportarSeries $accion): RedirectResponse
    {
        ['importadas' => $importadas, 'avisos' => $avisos] = $accion->ejecutar($request->user(), $empresa);
        $cantidad = count($importadas);
        $mensaje = match (true) {
            $cantidad === 0 => 'No había series nuevas en la API para este entorno.',
            $cantidad === 1 => "Se trajo la serie {$importadas[0]} de la API.",
            default => "Se trajeron {$cantidad} series de la API: ".implode(', ', $importadas).'.',
        };

        Inertia::flash('toast', [
            'type' => $avisos !== [] ? 'warning' : ($cantidad === 0 ? 'info' : 'success'),
            'message' => trim($mensaje.' '.implode(' ', $avisos)),
        ]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, Empresa $empresa, Serie $serie): array
    {
        $request->merge(['serie' => Str::upper($request->string('serie')->trim()->toString())]);
        $tipo = TipoComprobante::tryFrom($request->string('tipo_comprobante')->toString());

        return $request->validate([
            'sucursal_id' => ['required', 'integer', Rule::exists('sucursales', 'id')->where('empresa_id', $empresa->id)],
            'tipo_comprobante' => ['required', Rule::enum(TipoComprobante::class)],
            'entorno' => ['required', Rule::enum(Entorno::class)],
            'serie' => [
                'required', 'string',
                ...($tipo ? ['regex:'.$tipo->patronSerie()] : []),
                Rule::unique('series')
                    ->where('empresa_id', $empresa->id)
                    ->where('entorno', $request->string('entorno')->toString())
                    ->where('tipo_comprobante', $tipo?->value)
                    ->ignore($serie),
            ],
            'ultimo_correlativo' => ['required', 'integer', 'between:0,99999999'],
            'activa' => ['required', 'boolean'],
        ], [
            'sucursal_id.exists' => 'Elige una sucursal de esta empresa.',
            'serie.regex' => 'Son 4 caracteres: F… para facturas, B… para boletas y F… o B… para notas de crédito.',
            'serie.unique' => 'Esta empresa ya tiene esa serie para ese comprobante y entorno.',
        ]);
    }
}
