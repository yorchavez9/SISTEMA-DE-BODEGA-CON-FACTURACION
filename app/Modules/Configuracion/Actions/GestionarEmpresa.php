<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dependencias;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Alta, cambios, baja y eliminación de empresas. Lo emitido manda: una empresa
 * con historia solo se desactiva, y en la API nunca se borra nada.
 */
class GestionarEmpresa
{
    /** Datos fiscales que la API también guarda: el RUC no se puede cambiar allí. */
    private const array FISCALES = ['razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito'];

    public function __construct(
        private readonly GuardarAuditado $guardar,
        private readonly Auditor $auditor,
        private readonly CuentaEnApi $cuenta,
        private readonly ApiSunatClient $api,
        private readonly GestionarCuentaApi $cuentaApi,
    ) {}

    /**
     * Emitió algo real ante SUNAT (en producción): su RUC ya no se cambia.
     * Lo emitido en pruebas no cuenta: mientras se prueba, el RUC se corrige.
     */
    public static function emitioEnProduccion(int $empresa): bool
    {
        return Comprobante::query()->where('empresa_id', $empresa)->where('entorno', Entorno::Produccion)->exists()
            || GuiaRemision::query()->where('empresa_id', $empresa)->where('entorno', Entorno::Produccion)->exists();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  string|null  $sucursal  Nombre de su sucursal principal (0000), si se crea junto con ella.
     */
    public function crear(User $actor, array $datos, ?string $sucursal): Empresa
    {
        return DB::transaction(function () use ($actor, $datos, $sucursal): Empresa {
            $empresa = new Empresa;
            $this->guardar->ejecutar($actor, $empresa, $datos, AccionAuditada::EmpresaCreada, $empresa->fill($datos)->nombre());

            if ($sucursal !== null) {
                $this->guardar->ejecutar($actor, new Sucursal, [
                    'empresa_id' => $empresa->id,
                    'nombre' => $sucursal,
                    'cod_local' => Sucursal::COD_PRINCIPAL,
                    'direccion' => $datos['direccion'],
                    'ubigeo' => $datos['ubigeo'],
                    'telefono' => $datos['telefono'] ?? null,
                    'activa' => true,
                ], AccionAuditada::SucursalCreada, $sucursal);
            }

            return $empresa;
        });
    }

    /**
     * Con una sola empresa: empieza con otra desde cero. La actual debe estar
     * desconectada de la API; queda desactivada con sus sucursales, y su
     * historia (ventas, comprobantes, kardex) se conserva.
     *
     * @param  array<string, mixed>  $datos
     */
    public function reemplazar(User $actor, array $datos, string $sucursal): Empresa
    {
        return DB::transaction(function () use ($actor, $datos, $sucursal): Empresa {
            $actuales = Empresa::query()->with('conexion')->where('activa', true)->lockForUpdate()->get();

            foreach ($actuales as $actual) {
                if ($actual->conexion !== null && ! $actual->conexion->desconectada()) {
                    throw new ConfiguracionInvalida("Primero desconecta {$actual->nombre()} de la API de facturación.");
                }
            }

            $nueva = $this->crear($actor, $datos, $sucursal);

            foreach ($actuales as $actual) {
                $this->cambiarEstado($actor, $actual, false);
            }

            return $nueva;
        });
    }

    /**
     * Si la API ya tiene la cuenta, primero se cambia allí: el comprobante sale
     * con los datos que ella guarda.
     *
     * @param  array<string, mixed>  $datos
     * @return bool Si la API confirmó los datos fiscales.
     */
    public function actualizar(User $actor, Empresa $empresa, array $datos): bool
    {
        $cambiaRuc = $empresa->ruc !== $datos['ruc'];

        if ($cambiaRuc && self::emitioEnProduccion($empresa->id)) {
            throw new ConfiguracionInvalida('Esta empresa ya emitió comprobantes reales con su RUC: no se puede cambiar. Si es otro contribuyente, desconéctala de la API y empieza con otra empresa.');
        }

        // La cuenta de la API es del RUC anterior: se desconecta, y el nuevo abre la suya.
        if ($cambiaRuc && $empresa->conexion !== null && ! $empresa->conexion->desconectada()) {
            $this->cuentaApi->desconectar($actor, $empresa);
            $empresa->unsetRelation('conexion');
        }

        $fiscales = array_intersect_key($datos, array_flip(self::FISCALES));
        $cambiaFiscal = $fiscales !== array_intersect_key($empresa->only(self::FISCALES), $fiscales);
        $conexion = $cambiaRuc ? null : $this->cuenta->verificada($empresa);

        if ($cambiaFiscal && $conexion !== null) {
            $this->cuenta->actualizar($empresa, array_filter($fiscales, filled(...)));
        }

        if ($cambiaRuc) {
            // Lo verificado y lo confirmado era del RUC anterior.
            $empresa->sincronizada_at = null;
        }

        $this->guardar->ejecutar($actor, $empresa, $datos, AccionAuditada::EmpresaActualizada, $empresa->nombre(), function () use ($empresa, $cambiaRuc): void {
            if ($cambiaRuc) {
                $empresa->conexion?->forceFill(['verificada_at' => null])->save();
            }

            $empresa->completarSucursalPrincipal();
        });

        return $conexion !== null;
    }

    /** Desactivarla apaga también sus sucursales; reactivarla no las enciende solas. */
    public function cambiarEstado(User $actor, Empresa $empresa, bool $activa): void
    {
        if ($activa === $empresa->activa) {
            return;
        }

        DB::transaction(function () use ($actor, $empresa, $activa): void {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail($empresa->id);

            if (! $activa) {
                $this->comprobarBaja($empresa);
                $empresa->sucursales()->update(['activa' => false]);
            }

            $this->guardar->ejecutar($actor, $empresa, ['activa' => $activa], AccionAuditada::EmpresaActualizada, $empresa->nombre());
        });
    }

    /** Solo sin historia. Su cuenta en la API, si la tiene, queda intacta. */
    public function eliminar(User $actor, Empresa $empresa): void
    {
        DB::transaction(function () use ($actor, $empresa): void {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail($empresa->id);

            if (Empresa::query()->count() === 1) {
                throw new ConfiguracionInvalida('Es la única empresa del sistema: no se puede eliminar.');
            }

            $usada = Dependencias::de('empresas', $empresa->id, ignorar: ['conexiones_facturacion']);

            if ($usada !== []) {
                throw new ConfiguracionInvalida("{$empresa->nombre()} tiene sucursales, series o comprobantes. Para conservar su historia no se elimina: desactívala.");
            }

            $this->auditor->registrar(AccionAuditada::EmpresaEliminada, $actor, $empresa, $empresa->nombre(), antes: $empresa->only(['ruc', 'razon_social']));
            $logo = $empresa->logo_path;
            $empresa->delete();

            if ($logo !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($logo));
            }
        });
    }

    /** El logo se guarda aquí y, si la cuenta ya existe, también en la API para sus PDF. */
    public function guardarLogo(User $actor, Empresa $empresa, UploadedFile $logo): bool
    {
        $conexion = $this->cuenta->verificada($empresa);

        if ($conexion !== null) {
            $this->cuenta->datos($conexion, $empresa);
            $this->api->subirLogo($conexion, $logo);
        }

        $anterior = $empresa->logo_path;
        $ruta = $logo->store("empresas/{$empresa->id}", 'local') ?: throw new ConfiguracionInvalida('No se pudo guardar el logo. Vuelve a intentarlo.');

        $this->guardar->ejecutar($actor, $empresa, ['logo_path' => $ruta], AccionAuditada::EmpresaActualizada, 'Logo');

        if ($anterior !== null && $anterior !== $ruta) {
            Storage::disk('local')->delete($anterior);
        }

        return $conexion !== null;
    }

    private function comprobarBaja(Empresa $empresa): void
    {
        $sucursales = $empresa->sucursales()->pluck('id');

        if (! Sucursal::query()->where('activa', true)->whereNotIn('id', $sucursales)->exists()) {
            throw new ConfiguracionInvalida('Debe quedar al menos una sucursal activa de otra empresa para seguir trabajando.');
        }

        if (Comprobante::haySinRegistrar($empresa->id)) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} tiene comprobantes que SUNAT aún no recibe. Espera a que terminen o resuélvelos en Comprobantes.");
        }

        if (SesionCaja::query()->whereNull('cerrada_at')->whereHas('caja', fn ($caja) => $caja->whereIn('sucursal_id', $sucursales))->exists()) {
            throw new ConfiguracionInvalida("Hay cajas abiertas en sucursales de {$empresa->nombre()}. Ciérralas antes de desactivarla.");
        }
    }
}
