<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Rules\Ruc;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Lo que la API de facturación guarda de cada empresa: credenciales, certificado,
 * clave SOL y datos impresos. Los secretos van directo a la API: aquí solo se
 * guardan la API key y el secret, cifrados, y nunca vuelven al navegador.
 */
class GestionarCuentaApi
{
    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly CuentaEnApi $cuenta,
        private readonly GuardarAuditado $guardar,
        private readonly Auditor $auditor,
        private readonly ProbarConexiones $probar,
        private readonly CambiarTributacion $tributacion,
    ) {}

    /**
     * Guarda la dirección, las credenciales y el entorno de una cuenta que ya existe.
     * Sin credenciales nuevas se conservan las guardadas.
     */
    public function guardarConexion(User $actor, Empresa $empresa, string $baseUrl, Entorno $entorno, ?string $apiKey, ?string $apiSecret): void
    {
        $conexion = $empresa->conexion ?? new ConexionFacturacion(['empresa_id' => $empresa->id]);
        $otroDestino = $conexion->exists && ($conexion->base_url !== $baseUrl || $conexion->entorno !== $entorno);

        if ($otroDestino) {
            $this->exigirSinPendientes($empresa);
        }

        $datos = array_filter(['base_url' => $baseUrl, 'entorno' => $entorno, 'api_key' => $apiKey, 'api_secret' => $apiSecret], fn ($valor): bool => $valor !== null && $valor !== '');
        $conexion->verificada_at = null;

        $this->guardar->ejecutar($actor, $conexion, $datos, AccionAuditada::ConexionActualizada, "API de facturación de {$empresa->nombre()}", function () use ($actor, $empresa, $conexion, $datos, $otroDestino): void {
            $empresa->forceFill(['sincronizada_at' => null])->save();

            if ($otroDestino) {
                Serie::query()->where('empresa_id', $empresa->id)->update(['sincronizada_at' => null]);
            }

            if (isset($datos['api_key']) || isset($datos['api_secret'])) {
                $this->auditor->registrar(AccionAuditada::CredencialesReemplazadas, $actor, $conexion, "API de facturación de {$empresa->nombre()}");
            }
        });
    }

    /**
     * Deja de usar la cuenta de la API: se borran sus credenciales de aquí. La
     * empresa, sus ventas y sus comprobantes se conservan, y la cuenta sigue en
     * la API: se puede volver a conectar con sus credenciales o recuperarlas.
     */
    public function desconectar(User $actor, Empresa $empresa): void
    {
        DB::transaction(function () use ($actor, $empresa): void {
            $conexion = ConexionFacturacion::query()->where('empresa_id', $empresa->id)->lockForUpdate()->first();

            if ($conexion === null || $conexion->desconectada()) {
                throw new ConfiguracionInvalida("{$empresa->nombre()} no está conectada a la API.");
            }

            // Sin la cuenta, lo que falta enviar o resumir ya no llegaría a SUNAT. Lo de
            // pruebas con datos por corregir no vale ante SUNAT: no impide desconectarla.
            $pendientes = Comprobante::query()->where('empresa_id', $empresa->id)->where(fn ($consulta) => $consulta
                ->whereIn('estado', EstadoComprobante::enProceso())
                ->orWhere(fn ($reales) => $reales->where('estado', EstadoComprobante::ErrorDatos)->where('entorno', Entorno::Produccion)));

            if ($pendientes->exists()) {
                throw new ConfiguracionInvalida("{$empresa->nombre()} tiene comprobantes que SUNAT aún no confirma (por enviar, por resumir o con datos por corregir). Resuélvelos en Comprobantes antes de desconectarla.");
            }

            $guias = GuiaRemision::query()->where('empresa_id', $empresa->id)->where(fn ($consulta) => $consulta
                ->whereIn('estado', [EstadoGuia::PorEmitir, EstadoGuia::Enviada])
                ->orWhere(fn ($reales) => $reales->where('estado', EstadoGuia::ErrorDatos)->where('entorno', Entorno::Produccion)));

            if ($guias->exists()) {
                throw new ConfiguracionInvalida("{$empresa->nombre()} tiene guías de remisión que SUNAT aún no confirma. Resuélvelas antes de desconectarla.");
            }

            $conexion->forceFill([
                'api_key' => '', 'api_secret' => '',
                'verificada_at' => null, 'pausada_at' => null, 'pausa_motivo' => null,
            ])->save();
            Serie::query()->where('empresa_id', $empresa->id)->update(['sincronizada_at' => null]);
            $empresa->forceFill(['sincronizada_at' => null])->save();

            $this->auditor->registrar(AccionAuditada::ConexionDesconectada, $actor, $conexion, "API de facturación de {$empresa->nombre()}");
        });
    }

    /**
     * Abre la cuenta de la empresa en la API con su certificado y su clave SOL.
     * Las credenciales que devuelve se guardan en el acto: el secret no se
     * puede volver a consultar.
     *
     * @param  array<string, string|null>  $datos  plan, sol_user, sol_pass, client_id, client_secret y contrasena_certificado.
     */
    public function registrar(User $actor, Empresa $empresa, string $baseUrl, Entorno $entorno, array $datos, UploadedFile $certificado): void
    {
        if ($empresa->conexion !== null && $empresa->conexion->verificada_at !== null) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} ya tiene su cuenta en la API. Para cambiar el certificado o la clave SOL usa sus opciones.");
        }

        $faltan = array_keys(array_filter([
            'RUC' => $empresa->ruc, 'razón social' => $empresa->razon_social, 'dirección' => $empresa->direccion, 'ubigeo' => $empresa->ubigeo,
            'régimen' => $empresa->regimen,
        ], blank(...)));

        if ($faltan !== []) {
            throw new ConfiguracionInvalida('Antes completa estos datos de la empresa: '.implode(', ', $faltan).'.');
        }

        $respuesta = $this->api->registrar($baseUrl, [
            'ruc' => $empresa->ruc,
            'razon_social' => $empresa->razon_social,
            'nombre_comercial' => $empresa->nombre_comercial,
            'direccion' => $empresa->direccion,
            'ubigeo' => $empresa->ubigeo,
            'departamento' => $empresa->departamento,
            'provincia' => $empresa->provincia,
            'distrito' => $empresa->distrito,
            'sol_user' => $datos['sol_user'] ?? null,
            'sol_pass' => $datos['sol_pass'] ?? null,
            'client_id' => $datos['client_id'] ?? null,
            'client_secret' => $datos['client_secret'] ?? null,
            'contrasena_certificado' => $datos['contrasena_certificado'] ?? null,
            'entorno' => $entorno->value,
            'plan' => $datos['plan'] ?? null,
            'tax_regime' => $empresa->regimen?->value,
            'nrus_categoria' => $empresa->nrus_categoria,
        ], $certificado);

        $this->guardarCredenciales($actor, $empresa, $respuesta, $baseUrl, $entorno);
        $this->verificarYSincronizar($empresa);
    }

    /** La API cambia las credenciales y las anteriores dejan de servir en el acto. */
    /**
     * Trae a esta empresa los datos fiscales que tiene su cuenta en la API
     * (GET /empresa) y, si aquí falta, su régimen. Solo si la cuenta es del
     * mismo RUC o si aquí aún no hay uno. Después prueba la conexión.
     *
     * @return array{regimen: bool, verificada: bool, aviso: string|null}
     */
    public function importar(User $actor, Empresa $empresa): array
    {
        $conexion = $empresa->conexion ?? throw new ConfiguracionInvalida('Primero guarda la conexión con la API en Facturación electrónica.');
        $datos = $this->api->empresa($conexion);
        $ruc = is_string($datos['ruc'] ?? null) ? $datos['ruc'] : '';

        if (! Ruc::esValido($ruc)) {
            throw new FallaDeFacturacion('La API no devolvió un RUC válido. No se cambió nada.');
        }

        if ($empresa->ruc !== null && $empresa->ruc !== $ruc) {
            throw new ConfiguracionInvalida("Las credenciales guardadas son del RUC {$ruc}, pero esta empresa tiene el RUC {$empresa->ruc}. No se cambió nada.");
        }

        if (Empresa::query()->where('ruc', $ruc)->whereKeyNot($empresa->id)->exists()) {
            throw new ConfiguracionInvalida("Otra empresa ya tiene el RUC {$ruc}. No se cambió nada.");
        }

        $texto = function (string $campo, int $maximo) use ($datos): ?string {
            $valor = is_string($datos[$campo] ?? null) ? trim($datos[$campo]) : '';

            return $valor === '' ? null : mb_substr($valor, 0, $maximo);
        };
        $ubigeo = $texto('ubigeo', 6);

        // Lo que la API no tiene se conserva tal como está aquí.
        $nuevos = array_filter([
            'ruc' => $ruc,
            'razon_social' => $texto('razon_social', 255),
            'nombre_comercial' => $texto('nombre_comercial', 255),
            'direccion' => $texto('direccion', 255),
            'ubigeo' => $ubigeo !== null && preg_match('/^\d{6}$/D', $ubigeo) === 1 ? $ubigeo : null,
            'departamento' => $texto('departamento', 60),
            'provincia' => $texto('provincia', 60),
            'distrito' => $texto('distrito', 60),
        ], fn (?string $valor): bool => $valor !== null);

        $regimen = $empresa->regimen === null ? Regimen::tryFrom(is_string($datos['tax_regime'] ?? null) ? $datos['tax_regime'] : '') : null;
        $tasa = $datos['tasa_igv_vigente'] ?? null;
        $categoria = $datos['nrus_categoria'] ?? null;

        if ($regimen !== null && is_numeric($tasa)) {
            $nuevos['regimen'] = $regimen;
            $nuevos['igv_tasa'] = (string) BigDecimal::of((string) $tasa)->toScale(2, RoundingMode::HalfUp);
            $nuevos['nrus_categoria'] = $regimen === Regimen::NuevoRus && is_numeric($categoria) ? (int) $categoria : null;
        } else {
            $regimen = null;
        }

        $this->guardar->ejecutar($actor, $empresa, $nuevos, AccionAuditada::EmpresaActualizada, $empresa->nombre(), function () use ($empresa, $regimen): void {
            if ($regimen !== null) {
                // Es el mismo que tiene la API: ya están de acuerdo.
                $empresa->forceFill(['sincronizada_at' => now()])->save();
            }

            $empresa->completarSucursalPrincipal();
        });

        try {
            $this->probar->facturacion($empresa->refresh());
        } catch (ConfiguracionInvalida|FallaDeFacturacion $error) {
            return ['regimen' => $regimen !== null, 'verificada' => false, 'aviso' => $error->getMessage()];
        }

        return ['regimen' => $regimen !== null, 'verificada' => true, 'aviso' => null];
    }

    public function regenerar(User $actor, Empresa $empresa): void
    {
        $conexion = $this->cuenta->exigir($empresa);
        $this->exigirSinPendientes($empresa);
        $this->cuenta->datos($conexion, $empresa);

        $this->guardarCredenciales($actor, $empresa, $this->api->regenerarCredenciales($conexion), $conexion->base_url, $conexion->entorno);
        $this->probar->facturacion($empresa->refresh());
    }

    /** La API envía un código al correo de la empresa. */
    public function solicitarRecuperacion(Empresa $empresa, string $baseUrl): void
    {
        $this->api->solicitarRecuperacion($baseUrl, $empresa->ruc ?? throw new ConfiguracionInvalida("Primero registra el RUC de {$empresa->nombre()}."));
    }

    /** Con el código del correo, la API entrega credenciales nuevas. */
    public function verificarRecuperacion(User $actor, Empresa $empresa, string $baseUrl, string $token): void
    {
        if ($empresa->conexion !== null && $empresa->conexion->base_url === $baseUrl) {
            $this->exigirSinPendientes($empresa);
        }

        $this->guardarCredenciales($actor, $empresa, $this->api->verificarRecuperacion($baseUrl, $token), $baseUrl, $empresa->conexion->entorno ?? Entorno::Beta);
        $this->verificarYSincronizar($empresa, tomarEntorno: true);
    }

    public function subirCertificado(User $actor, Empresa $empresa, UploadedFile $certificado, ?string $contrasena): void
    {
        $conexion = $this->cuenta->exigir($empresa);
        $this->cuenta->datos($conexion, $empresa);
        $this->api->subirCertificado($conexion, $certificado, $contrasena);

        $this->auditor->registrar(AccionAuditada::CertificadoActualizado, $actor, $empresa, $empresa->nombre(), despues: ['archivo' => $certificado->getClientOriginalName()]);
    }

    /**
     * Clave SOL y credenciales de la API de SUNAT (guías). Solo viaja lo que se escribió.
     *
     * @param  array<string, string|null>  $datos
     */
    public function guardarSunat(User $actor, Empresa $empresa, array $datos): void
    {
        $datos = array_filter($datos, filled(...));

        if ($datos === []) {
            throw new ConfiguracionInvalida('Escribe al menos un dato para cambiar.');
        }

        $this->cuenta->actualizar($empresa, $datos);

        $this->auditor->registrar(AccionAuditada::CredencialesSunatActualizadas, $actor, $empresa, $empresa->nombre(), despues: ['campos' => array_keys($datos)]);
    }

    /**
     * Teléfonos, correos, cuentas, billeteras y mensajes que la API imprime en
     * sus comprobantes. Viven solo allí.
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardarImpresos(User $actor, Empresa $empresa, array $datos): void
    {
        $this->cuenta->actualizar($empresa, $datos);

        $this->auditor->registrar(AccionAuditada::EmpresaActualizada, $actor, $empresa, "Datos impresos de {$empresa->nombre()}", despues: ['campos' => array_keys($datos)]);
    }

    /** @param  array<string, mixed>  $respuesta */
    private function guardarCredenciales(User $actor, Empresa $empresa, array $respuesta, string $baseUrl, Entorno $entorno): void
    {
        $clave = $respuesta['api_key'] ?? null;
        $secreto = $respuesta['api_secret'] ?? null;

        if (! is_string($clave) || $clave === '' || ! is_string($secreto) || $secreto === '') {
            throw new FallaDeFacturacion('La API no devolvió las credenciales. Revisa la cuenta en la API antes de volver a intentarlo.');
        }

        DB::transaction(function () use ($actor, $empresa, $clave, $secreto, $baseUrl, $entorno): void {
            $conexion = $empresa->conexion ?? new ConexionFacturacion(['empresa_id' => $empresa->id]);
            $conexion->forceFill([
                'base_url' => $baseUrl, 'api_key' => $clave, 'api_secret' => $secreto, 'entorno' => $entorno,
                'verificada_at' => null, 'pausada_at' => null, 'pausa_motivo' => null,
            ])->save();
            $empresa->setRelation('conexion', $conexion);

            $this->auditor->registrar(AccionAuditada::CredencialesReemplazadas, $actor, $conexion, "API de facturación de {$empresa->nombre()}");
        });
    }

    /** Las credenciales ya están a salvo: si algo falla aquí, basta con volver a probar. */
    private function verificarYSincronizar(Empresa $empresa, bool $tomarEntorno = false): void
    {
        Serie::query()->where('empresa_id', $empresa->id)->update(['sincronizada_at' => null]);
        $empresa->forceFill(['sincronizada_at' => null])->save();

        try {
            $this->probar->facturacion($empresa, $tomarEntorno);
            $this->tributacion->sincronizarGuardado($empresa);
        } catch (ConfiguracionInvalida|FallaDeFacturacion $falla) {
            throw new ConfiguracionInvalida('Las credenciales quedaron guardadas, pero la verificación falló: '.$falla->getMessage().' Vuelve a probar la conexión.');
        }
    }

    private function exigirSinPendientes(Empresa $empresa): void
    {
        if (Comprobante::query()->where('empresa_id', $empresa->id)->whereIn('estado', EstadoComprobante::enProceso())->exists()) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} tiene comprobantes en proceso. Espera a que terminen antes de cambiar su conexión.");
        }
    }
}
