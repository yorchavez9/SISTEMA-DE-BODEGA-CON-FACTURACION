<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GestionarCuentaApi;
use App\Modules\Configuracion\Actions\ProbarConexiones;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Rules\UrlDeApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * La cuenta de cada empresa en la API de facturación. Lo secreto (clave SOL,
 * certificado, credenciales) se escribe aquí y viaja a la API: nunca vuelve
 * al navegador.
 */
class FacturacionEmpresaController extends Controller
{
    private const string AVISO_PRODUCCION = 'Confirma que emitirás comprobantes reales ante SUNAT.';

    public function conexion(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $conexion = $empresa->conexion;
        $this->normalizarUrl($request);

        // Con otra dirección se piden de nuevo: las guardadas no deben enviarse a un servidor distinto.
        $exigir = $conexion === null || $conexion->base_url !== $request->input('base_url') || $conexion->api_key === '' || $conexion->api_secret === '';

        $request->validate([
            'base_url' => ['required', 'string', 'max:255', new UrlDeApi],
            'api_key' => [Rule::requiredIf($exigir), 'nullable', 'string', 'max:500'],
            'api_secret' => [Rule::requiredIf($exigir), 'nullable', 'string', 'max:500'],
            'entorno' => ['required', Rule::enum(Entorno::class)],
            'confirmado' => [$this->pasaAProduccion($request, $empresa) ? 'accepted' : 'exclude'],
        ], [
            'api_key.required' => 'Escribe la API key de esta dirección.',
            'api_secret.required' => 'Escribe el API secret de esta dirección.',
            'confirmado.accepted' => self::AVISO_PRODUCCION,
        ]);
        $accion->guardarConexion(
            $request->user(),
            $empresa,
            $request->string('base_url')->toString(),
            $request->enum('entorno', Entorno::class) ?? Entorno::Beta,
            $request->filled('api_key') ? $request->string('api_key')->toString() : null,
            $request->filled('api_secret') ? $request->string('api_secret')->toString() : null,
        );

        return $this->listo('Conexión guardada. Pruébala para verificarla.');
    }

    public function desconectar(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $request->validate(['confirmado' => ['accepted']], ['confirmado.accepted' => 'Confirma que quieres desconectarla.']);

        $accion->desconectar($request->user(), $empresa);

        return $this->listo("{$empresa->nombre()} quedó desconectada de la API. Sus ventas y comprobantes se conservan.");
    }

    public function probar(Empresa $empresa, ProbarConexiones $probar): RedirectResponse
    {
        $probar->facturacion($empresa);

        return $this->listo("La API respondió con el RUC de {$empresa->nombre()}.");
    }

    public function importar(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $resultado = $accion->importar($request->user(), $empresa);
        $traidos = $resultado['regimen'] ? 'Se trajeron sus datos fiscales y su régimen de la API.' : 'Se trajeron sus datos fiscales de la API.';

        return $resultado['verificada']
            ? $this->listo("{$traidos} La conexión quedó verificada.")
            : $this->listo("{$traidos} Pero la conexión no se pudo verificar: {$resultado['aviso']}", 'info');
    }

    public function registrar(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $this->normalizarUrl($request);

        $datos = $request->validate([
            'base_url' => ['required', 'string', 'max:255', new UrlDeApi],
            'entorno' => ['required', Rule::enum(Entorno::class)],
            'plan' => ['required', Rule::in(['free', 'pro', 'business'])],
            'sol_user' => ['required', 'string', 'max:20'],
            'sol_pass' => ['required', 'string', 'max:50'],
            'client_id' => ['nullable', 'string', 'max:100'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            ...$this->reglasCertificado($request),
            'confirmado' => [$this->pasaAProduccion($request, $empresa) ? 'accepted' : 'exclude'],
        ], [
            'confirmado.accepted' => self::AVISO_PRODUCCION,
            ...$this->mensajesCertificado(),
        ]);
        $accion->registrar(
            $request->user(),
            $empresa,
            $request->string('base_url')->toString(),
            $request->enum('entorno', Entorno::class) ?? Entorno::Beta,
            array_map(fn ($valor): ?string => is_string($valor) ? $valor : null, Arr::only($datos, ['plan', 'sol_user', 'sol_pass', 'client_id', 'client_secret', 'contrasena_certificado'])),
            $request->file('certificado'),
        );

        return $this->listo("{$empresa->nombre()} ya tiene su cuenta en la API y quedó verificada.");
    }

    public function certificado(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $datos = $request->validate($this->reglasCertificado($request), $this->mensajesCertificado());

        $accion->subirCertificado($request->user(), $empresa, $request->file('certificado'), $datos['contrasena_certificado'] ?? null);

        return $this->listo('La API aceptó el certificado digital.');
    }

    public function sunat(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $datos = $request->validate([
            'sol_user' => ['nullable', 'string', 'max:20'],
            'sol_pass' => ['nullable', 'string', 'max:50'],
            'client_id' => ['nullable', 'string', 'max:100'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $accion->guardarSunat($request->user(), $empresa, $datos);

        return $this->listo('La API guardó las credenciales de SUNAT.');
    }

    public function impresos(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $request->merge(['url_webhook' => $request->string('url_webhook')->trim()->toString() ?: null]);

        $datos = $request->validate([
            'telefonos' => ['present', 'array', 'max:5'],
            'telefonos.*' => ['required', 'string', 'max:20'],
            'emails' => ['present', 'array', 'max:5'],
            'emails.*' => ['required', 'email', 'max:100'],
            'cuentas_bancarias' => ['present', 'array', 'max:5'],
            'cuentas_bancarias.*.banco' => ['required', 'string', 'max:50'],
            'cuentas_bancarias.*.tipo_cuenta' => ['required', 'string', 'max:30'],
            'cuentas_bancarias.*.moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'cuentas_bancarias.*.numero' => ['required', 'string', 'max:30'],
            'cuentas_bancarias.*.cci' => ['nullable', 'string', 'max:25'],
            'cuentas_bancarias.*.titular' => ['nullable', 'string', 'max:100'],
            'billeteras_digitales' => ['present', 'array', 'max:5'],
            'billeteras_digitales.*.tipo' => ['required', Rule::in(['yape', 'plin', 'tunki', 'otro'])],
            'billeteras_digitales.*.numero' => ['required', 'string', 'max:20'],
            'billeteras_digitales.*.titular' => ['nullable', 'string', 'max:100'],
            'mensaje_agradecimiento' => ['nullable', 'string', 'max:500'],
            'mensaje_promocional' => ['nullable', 'string', 'max:500'],
            'url_webhook' => ['nullable', 'string', 'max:500', new UrlDeApi],
        ], [
            'telefonos.max' => 'Hasta 5 teléfonos.',
            'emails.max' => 'Hasta 5 correos.',
            'cuentas_bancarias.max' => 'Hasta 5 cuentas.',
            'billeteras_digitales.max' => 'Hasta 5 billeteras.',
        ]);

        // La API ignora los campos vacíos: un mensaje o un webhook no se pueden borrar desde aquí.
        $accion->guardarImpresos($request->user(), $empresa, array_filter($datos, fn ($valor): bool => $valor !== null));

        return $this->listo('La API guardó los datos que imprime en los comprobantes.');
    }

    public function regenerar(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $request->validate(['confirmado' => ['accepted']], ['confirmado.accepted' => 'Confirma que las credenciales actuales dejarán de servir.']);

        $accion->regenerar($request->user(), $empresa);

        return $this->listo('Credenciales nuevas guardadas y verificadas. Las anteriores ya no sirven.');
    }

    public function solicitarRecuperacion(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $this->normalizarUrl($request);
        $datos = $request->validate(['base_url' => ['required', 'string', 'max:255', new UrlDeApi]]);

        $accion->solicitarRecuperacion($empresa, $datos['base_url']);

        return $this->listo('Si la API tiene un correo para esta empresa, allí llegará un código para recuperar las credenciales.', 'info');
    }

    public function verificarRecuperacion(Request $request, Empresa $empresa, GestionarCuentaApi $accion): RedirectResponse
    {
        $this->normalizarUrl($request);
        $datos = $request->validate([
            'base_url' => ['required', 'string', 'max:255', new UrlDeApi],
            'token' => ['required', 'string', 'size:64'],
        ], ['token.size' => 'El código tiene 64 caracteres: cópialo completo del correo.']);

        $accion->verificarRecuperacion($request->user(), $empresa, $datos['base_url'], $datos['token']);

        return $this->listo('Credenciales recuperadas, guardadas y verificadas.');
    }

    /** @return array<string, list<mixed>> */
    private function reglasCertificado(Request $request): array
    {
        $extension = strtolower((string) $request->file('certificado')?->getClientOriginalExtension());

        return [
            // La API admite hasta 100 KB.
            'certificado' => ['required', 'file', 'max:100', 'extensions:pfx,p12,pem,cer,crt'],
            'contrasena_certificado' => [in_array($extension, ['pfx', 'p12'], true) ? 'required' : 'nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    private function mensajesCertificado(): array
    {
        return [
            'certificado.extensions' => 'Sube el certificado en .pfx, .p12, .pem, .cer o .crt.',
            'certificado.max' => 'El certificado no puede pasar de 100 KB.',
            'contrasena_certificado.required' => 'Los certificados .pfx y .p12 llevan contraseña.',
        ];
    }

    private function pasaAProduccion(Request $request, Empresa $empresa): bool
    {
        return $request->input('entorno') === Entorno::Produccion->value && $empresa->conexion?->entorno !== Entorno::Produccion;
    }

    private function normalizarUrl(Request $request): void
    {
        $request->merge(['base_url' => rtrim($request->string('base_url')->trim()->toString(), '/')]);
    }

    private function listo(string $mensaje, string $tipo = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $tipo, 'message' => $mensaje]);

        return back();
    }
}
