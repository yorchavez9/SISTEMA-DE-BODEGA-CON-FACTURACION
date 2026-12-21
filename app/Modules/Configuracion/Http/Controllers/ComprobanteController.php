<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\CambiarTributacion;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Actions\SincronizarSeries;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Support\Opciones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Régimen, IGV, envío de boletas y series. */
class ComprobanteController extends Controller
{
    public function index(): Response
    {
        $empresa = Empresa::actual();

        return Inertia::render('configuracion/comprobantes', [
            'tributacion' => [
                'regimen' => $empresa->regimen?->value,
                'regimen_nombre' => $empresa->regimen?->etiqueta(),
                'nrus_categoria' => $empresa->nrus_categoria,
                'igv_tasa' => $empresa->igv_tasa,
                'sincronizada' => $empresa->sincronizada_at !== null,
            ],
            'conexionVerificada' => ConexionFacturacion::actual()?->verificada_at !== null,
            'boletas' => ['modo' => $empresa->modo_envio_boletas->value, 'hora' => $empresa->hora_resumen],
            'series' => Serie::query()->with('sucursal')->withExists('comprobantes')->orderBy('entorno')->orderBy('sucursal_id')->orderBy('tipo_comprobante')->orderBy('serie')->get()
                ->map(fn (Serie $serie): array => [
                    'id' => $serie->id,
                    'sucursal_id' => $serie->sucursal_id,
                    'sucursal' => $serie->sucursal->nombre,
                    'tipo_comprobante' => $serie->tipo_comprobante->value,
                    'tipo' => $serie->tipo_comprobante->etiqueta(),
                    'serie' => $serie->serie,
                    'ultimo_correlativo' => $serie->ultimo_correlativo,
                    'entorno' => $serie->entorno->value,
                    'entorno_nombre' => $serie->entorno->etiqueta(),
                    'activa' => $serie->activa,
                    'sincronizada' => $serie->sincronizada_at !== null,
                    'usada' => $serie->comprobantes_exists,
                ]),
            'opciones' => [
                'regimenes' => Opciones::de(Regimen::class),
                'tasas' => config()->array('bodega.igv_tasas'),
                'modos' => Opciones::de(ModoEnvioBoletas::class),
                'tipos' => Opciones::de(TipoComprobante::class),
                'entornos' => Opciones::de(Entorno::class),
                'sucursales' => Sucursal::query()->where('activa', true)->orderBy('cod_local')->get(['id', 'nombre']),
            ],
        ]);
    }

    public function tributacion(Request $request, CambiarTributacion $accion): RedirectResponse
    {
        $datos = $request->validate([
            'regimen' => ['required', Rule::enum(Regimen::class)],
            'nrus_categoria' => ['nullable', 'required_if:regimen,rus', Rule::in([1, 2])],
            'igv_tasa' => ['exclude_if:regimen,rus', 'required', Rule::in(config()->array('bodega.igv_tasas'))],
            'confirmado' => ['accepted'],
        ], [
            'nrus_categoria.required_if' => 'Elige la categoría del Nuevo RUS.',
            'confirmado.accepted' => 'Marca la casilla para confirmar.',
        ]);

        $sincronizado = $accion->ejecutar(
            $request->user(),
            Regimen::from($datos['regimen']),
            isset($datos['nrus_categoria']) ? (int) $datos['nrus_categoria'] : null,
            $datos['igv_tasa'] ?? '0.00',
        );

        Inertia::flash('toast', $sincronizado
            ? ['type' => 'success', 'message' => 'Régimen e IGV guardados y confirmados por la API.']
            : ['type' => 'info', 'message' => 'Régimen e IGV guardados. Falta enviarlos a la API de facturación.']);

        return back();
    }

    public function boletas(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'modo_envio_boletas' => ['required', Rule::enum(ModoEnvioBoletas::class)],
            'hora_resumen' => ['required', 'date_format:H:i'],
        ]);

        $guardar->ejecutar($request->user(), Empresa::actual(), $datos, AccionAuditada::PreferenciasActualizadas, 'Envío de boletas');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Envío de boletas guardado.']);

        return back();
    }

    public function crearSerie(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarSerie($request, new Serie, $guardar, AccionAuditada::SerieCreada);
    }

    public function actualizarSerie(Request $request, Serie $serie, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarSerie($request, $serie, $guardar, AccionAuditada::SerieActualizada);
    }

    public function sincronizarSeries(Request $request, SincronizarSeries $accion): RedirectResponse
    {
        $cantidad = $accion->ejecutar($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $cantidad === 1 ? 'La API ya conoce tu serie.' : "La API ya conoce tus {$cantidad} series."]);

        return back();
    }

    private function guardarSerie(Request $request, Serie $serie, GuardarAuditado $guardar, AccionAuditada $accion): RedirectResponse
    {
        $request->merge(['serie' => Str::upper($request->string('serie')->toString())]);

        $tipo = TipoComprobante::tryFrom($request->string('tipo_comprobante')->toString());

        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer', Rule::exists('sucursales', 'id')],
            'tipo_comprobante' => ['required', Rule::enum(TipoComprobante::class)],
            'entorno' => ['required', Rule::enum(Entorno::class)],
            'serie' => [
                'required', 'string',
                ...($tipo ? ['regex:'.$tipo->patronSerie()] : []),
                Rule::unique('series')
                    ->where('entorno', $request->string('entorno')->toString())
                    ->where('tipo_comprobante', $tipo?->value)
                    ->ignore($serie),
            ],
            'ultimo_correlativo' => ['required', 'integer', 'between:0,99999999'],
            'activa' => ['required', 'boolean'],
        ], ['serie.regex' => 'Son 4 caracteres: F… para facturas, B… para boletas y F… o B… para notas de crédito.']);

        // Con números ya usados, moverla o renumerarla duplicaría comprobantes: solo se activa o desactiva.
        $usada = $serie->exists && $serie->comprobantes()->exists();

        if ($usada) {
            unset($datos['ultimo_correlativo']);
        }

        $serie->fill($datos);
        $cambia = $serie->isDirty(['sucursal_id', 'tipo_comprobante', 'entorno', 'serie', 'ultimo_correlativo']);
        $serie->discardChanges();

        if ($cambia && $usada) {
            throw new ConfiguracionInvalida("La serie {$serie->serie} ya tiene comprobantes: solo puedes activarla o desactivarla.");
        }

        if ($cambia) {
            $serie->sincronizada_at = null;
        }

        $guardar->ejecutar($request->user(), $serie, $datos, $accion, $datos['serie']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $serie->sincronizada_at === null ? 'Serie guardada. Falta enviarla a la API.' : 'Serie guardada.']);

        return back();
    }
}
