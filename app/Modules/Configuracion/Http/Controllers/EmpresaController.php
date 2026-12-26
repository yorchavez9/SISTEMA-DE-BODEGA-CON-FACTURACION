<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarEmpresa;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\Permiso;
use App\Rules\Ruc;
use App\Support\Mascara;
use App\Support\Opciones;
use App\Support\ReducirImagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Empresas (RUC) y su configuración. */
class EmpresaController extends Controller
{
    /** Lado del logo guardado: nítido en el PDF A4 y en el ticket. */
    private const int LADO_LOGO = 800;

    /** Lo que la API guarda de la cuenta y se muestra aquí. Nunca credenciales. */
    private const array DE_LA_CUENTA = [
        'plan', 'entorno', 'activo', 'max_documentos_mes', 'documentos_este_mes', 'tiene_certificado', 'sol_user', 'tiene_sol_pass',
        'client_id', 'tiene_client_secret', 'tiene_webhook', 'telefonos', 'emails', 'cuentas_bancarias', 'billeteras_digitales',
        'mensaje_agradecimiento', 'mensaje_promocional', 'tax_regime', 'tasa_igv_vigente', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo',
    ];

    public function index(): Response|RedirectResponse
    {
        // Con una sola empresa no hay lista que elegir: se va directo a ella.
        $unica = config('bodega.multiempresa') ? null : Empresa::query()->orderByDesc('activa')->orderBy('id')->first();

        if ($unica !== null) {
            return to_route('configuracion.empresas.show', $unica);
        }

        $empresas = Empresa::query()->with(['conexion', 'sucursales:id,empresa_id,activa'])
            ->orderByDesc('activa')->orderBy('id')
            ->get();
        $usadas = Serie::query()->distinct()->pluck('empresa_id')->merge(Comprobante::query()->distinct()->pluck('empresa_id'))->unique();

        return Inertia::render('configuracion/empresas', [
            'empresas' => $empresas->map(fn (Empresa $empresa): array => [
                ...$empresa->only(['id', 'ruc', 'razon_social', 'nombre_comercial', 'activa']),
                'nombre' => $empresa->nombre(),
                'regimen' => $empresa->regimen?->etiqueta(),
                'sucursales' => $empresa->sucursales->count(),
                'sucursales_activas' => $empresa->sucursales->where('activa', true)->count(),
                'conexion' => $this->estadoConexion($empresa->conexion),
                'entorno' => $empresa->conexion?->entorno->etiqueta(),
                'logo' => $this->urlLogo($empresa),
                'eliminable' => $empresa->sucursales->isEmpty() && ! $usadas->contains($empresa->id) && $empresas->count() > 1,
            ]),
        ]);
    }

    public function store(Request $request, GestionarEmpresa $accion): RedirectResponse
    {
        abort_if(! config('bodega.multiempresa') && Empresa::query()->exists(), 403, 'Este sistema trabaja con una sola empresa.');

        $datos = $this->validar($request, null);
        $crearSucursal = $request->boolean('crear_sucursal');
        $sucursal = $request->validate([
            'sucursal_nombre' => [Rule::requiredIf($crearSucursal), 'nullable', 'string', 'max:100', Rule::unique('sucursales', 'nombre')],
        ], ['sucursal_nombre.unique' => 'Ya hay una sucursal con ese nombre.'])['sucursal_nombre'] ?? null;

        $empresa = $accion->crear($request->user(), $datos, $crearSucursal ? $sucursal : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$empresa->nombre()} registrada. Elige su régimen y conéctala a la API para emitir."]);

        return to_route('configuracion.empresas.show', $empresa);
    }

    /** Con una sola empresa: deja la actual (ya desconectada) y empieza con otra desde cero. */
    public function reemplazar(Request $request, GestionarEmpresa $accion): RedirectResponse
    {
        $datos = $this->validar($request, null);
        $sucursal = $request->validate([
            'sucursal_nombre' => ['required', 'string', 'max:100', Rule::unique('sucursales', 'nombre')],
            'confirmado' => ['accepted'],
        ], [
            'sucursal_nombre.unique' => 'Ya hay una sucursal con ese nombre (puede ser de la empresa anterior): elige otro.',
            'confirmado.accepted' => 'Confirma que la empresa actual quedará desactivada.',
        ])['sucursal_nombre'];

        $empresa = $accion->reemplazar($request->user(), $datos, $sucursal);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$empresa->nombre()} registrada desde cero. Elige su régimen y conéctala a la API para emitir."]);

        return to_route('configuracion.empresas.show', $empresa);
    }

    public function show(Request $request, Empresa $empresa, CuentaEnApi $cuenta): Response
    {
        $empresa->load('conexion');
        $conexion = $empresa->conexion;
        $puedeConexion = $request->user()->can(Permiso::ConexionesGestionar->value);

        return Inertia::render('configuracion/empresa', [
            'empresa' => [
                ...$empresa->only(['id', 'ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'telefono', 'email', 'activa']),
                'nombre' => $empresa->nombre(),
                'logo' => $this->urlLogo($empresa),
                'emitio' => Comprobante::query()->where('empresa_id', $empresa->id)->exists(),
                // Solo lo emitido en producción fija el RUC: en pruebas se puede corregir.
                'ruc_fijo' => GestionarEmpresa::emitioEnProduccion($empresa->id),
            ],
            // Con una sola empresa, ya desconectada de la API, se puede empezar con otra desde cero.
            // Una que nunca se conectó no lo necesita: sus datos se corrigen aquí mismo.
            'reemplazable' => ! config('bodega.multiempresa') && $empresa->activa && $conexion?->desconectada() === true,
            'tributacion' => [
                'regimen' => $empresa->regimen?->value,
                'regimen_nombre' => $empresa->regimen?->etiqueta(),
                'nrus_categoria' => $empresa->nrus_categoria,
                'igv_tasa' => $empresa->igv_tasa,
                'sincronizada' => $empresa->sincronizada_at !== null,
            ],
            'boletas' => ['modo' => $empresa->modo_envio_boletas->value, 'hora' => $empresa->hora_resumen],
            'cuenta_detracciones' => $empresa->cuenta_detracciones,
            'conexion' => $conexion === null ? null : [
                'base_url' => $conexion->base_url,
                'api_key' => $puedeConexion && ! $conexion->desconectada() ? Mascara::de($conexion->api_key) : null,
                'api_secret' => $puedeConexion && ! $conexion->desconectada() ? Mascara::de($conexion->api_secret) : null,
                'entorno' => $conexion->entorno->value,
                'entorno_nombre' => $conexion->entorno->etiqueta(),
                'estado' => $this->estadoConexion($conexion),
                'verificada_at' => $conexion->verificada_at?->toIso8601String(),
                'pausa_motivo' => $conexion->pausa_motivo,
            ],
            // Se consulta a la API después de pintar la página: si tarda o falla, lo demás ya está a la vista.
            'cuenta' => Inertia::defer(fn (): array => $this->cuenta($cuenta, $empresa)),
            'sucursales' => $empresa->sucursales()->orderBy('cod_local')->get()
                ->map(fn (Sucursal $sucursal): array => $sucursal->only(['id', 'nombre', 'cod_local', 'activa'])),
            'series' => Serie::query()->where('empresa_id', $empresa->id)->with('sucursal')->withExists('comprobantes')
                ->orderBy('entorno')->orderBy('sucursal_id')->orderBy('tipo_comprobante')->orderBy('serie')->get()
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
            'puedeConexion' => $puedeConexion,
            'opciones' => [
                'regimenes' => Opciones::de(Regimen::class),
                'tasas' => config()->array('bodega.igv_tasas'),
                'modos' => Opciones::de(ModoEnvioBoletas::class),
                'tipos' => Opciones::de(TipoComprobante::class),
                'entornos' => Opciones::de(Entorno::class),
                'planes' => [
                    ['valor' => 'free', 'etiqueta' => 'Gratuito'],
                    ['valor' => 'pro', 'etiqueta' => 'Pro'],
                    ['valor' => 'business', 'etiqueta' => 'Business'],
                ],
            ],
        ]);
    }

    public function update(Request $request, Empresa $empresa, GestionarEmpresa $accion): RedirectResponse
    {
        $confirmada = $accion->actualizar($request->user(), $empresa, $this->validar($request, $empresa));

        Inertia::flash('toast', ['type' => 'success', 'message' => $confirmada ? 'Datos guardados aquí y en la API de facturación.' : 'Datos de la empresa guardados.']);

        return back();
    }

    public function estado(Request $request, Empresa $empresa, GestionarEmpresa $accion): RedirectResponse
    {
        $activa = $request->validate(['activa' => ['required', 'boolean']])['activa'];
        // La única empresa no se desactiva: ninguna sucursal podría vender.
        abort_if(! config('bodega.multiempresa') && ! $activa, 403, 'La empresa del sistema no se puede desactivar.');

        $accion->cambiarEstado($request->user(), $empresa, (bool) $activa);

        Inertia::flash('toast', ['type' => 'success', 'message' => $activa
            ? "{$empresa->nombre()} está activa. Activa también las sucursales que vayan a trabajar."
            : "{$empresa->nombre()} y sus sucursales quedaron desactivadas."]);

        return back();
    }

    public function destroy(Request $request, Empresa $empresa, GestionarEmpresa $accion): RedirectResponse
    {
        $accion->eliminar($request->user(), $empresa);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$empresa->nombre()} eliminada."]);

        return to_route('configuracion.empresas.index');
    }

    public function guardarLogo(Request $request, Empresa $empresa, GestionarEmpresa $accion): RedirectResponse
    {
        // Puede venir pesado: se reduce y se guarda en PNG, que sirve igual para los PDF y la API.
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:10240', 'dimensions:max_width=6000,max_height=6000'],
        ], [
            'logo.mimes' => 'El logo debe ser PNG, JPG o WEBP.',
            'logo.max' => 'El logo puede pesar hasta 10 MB.',
            'logo.dimensions' => 'El logo puede medir hasta 6000 píxeles por lado.',
        ]);

        $logo = ReducirImagen::aPng($request->file('logo'), self::LADO_LOGO, 'logo');

        try {
            $enApi = $accion->guardarLogo($request->user(), $empresa, $logo);
        } finally {
            @unlink($logo->getPathname());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $enApi ? 'Logo actualizado aquí y en la API.' : 'Logo actualizado.']);

        return back();
    }

    public function logo(Empresa $empresa): StreamedResponse
    {
        $ruta = $empresa->logo_path;

        abort_if($ruta === null || Storage::disk('local')->missing($ruta), 404);

        return Storage::disk('local')->response($ruta);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Empresa $empresa): array
    {
        return $request->validate([
            'ruc' => ['required', 'string', new Ruc, Rule::unique('empresas', 'ruc')->ignore($empresa)],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['nullable', 'string', 'max:255'],
            'direccion' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'string', 'regex:/^\d{6}$/D'],
            'departamento' => ['required', 'string', 'max:60'],
            'provincia' => ['required', 'string', 'max:60'],
            'distrito' => ['required', 'string', 'max:60'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ], ['ruc.unique' => 'Ya hay una empresa con ese RUC.']);
    }

    /** @return array<string, mixed> */
    private function cuenta(CuentaEnApi $cuenta, Empresa $empresa): array
    {
        $conexion = $cuenta->verificada($empresa);

        if ($conexion === null) {
            return ['disponible' => false, 'error' => null];
        }

        try {
            return ['disponible' => true, 'error' => null, ...array_intersect_key($cuenta->datos($conexion, $empresa), array_flip(self::DE_LA_CUENTA))];
        } catch (FallaDeFacturacion $falla) {
            return ['disponible' => false, 'error' => $falla->getMessage()];
        }
    }

    private function estadoConexion(?ConexionFacturacion $conexion): string
    {
        return match (true) {
            $conexion === null => 'sin_conexion',
            $conexion->desconectada() => 'desconectada',
            $conexion->verificada_at === null => 'sin_verificar',
            $conexion->pausada_at !== null => 'pausada',
            default => 'verificada',
        };
    }

    private function urlLogo(Empresa $empresa): ?string
    {
        // La versión evita que el navegador muestre el logo anterior.
        return $empresa->logo_path ? route('configuracion.empresas.logo.ver', ['empresa' => $empresa->id, 'v' => md5($empresa->logo_path)]) : null;
    }
}
