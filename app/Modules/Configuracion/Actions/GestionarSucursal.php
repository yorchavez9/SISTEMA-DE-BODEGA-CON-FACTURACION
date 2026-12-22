<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\CuentaEnApi;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dependencias;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Las sucursales son establecimientos anexos de su empresa. En la API se
 * reconocen por su código de local: si la cuenta ya existe, los cambios se
 * hacen primero allí.
 */
class GestionarSucursal
{
    /** Cómo se nombra en pantalla lo que impide eliminar una sucursal. */
    private const array USOS = [
        'series' => 'series', 'comprobantes' => 'comprobantes', 'ventas' => 'ventas', 'compras' => 'compras',
        'cajas' => 'cajas usadas', 'movimientos_stock' => 'movimientos de inventario', 'existencias' => 'stock',
        'transferencias' => 'transferencias', 'conteos' => 'conteos', 'lotes' => 'lotes',
    ];

    public function __construct(
        private readonly GuardarAuditado $guardar,
        private readonly Auditor $auditor,
        private readonly CuentaEnApi $cuenta,
        private readonly ApiSunatClient $api,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     * @return bool Si la API confirmó el local.
     */
    public function crear(User $actor, array $datos): bool
    {
        $sucursal = new Sucursal($datos);
        $empresa = Empresa::query()->findOrFail($sucursal->empresa_id);

        if (! $empresa->activa) {
            throw new ConfiguracionInvalida("{$empresa->nombre()} está desactivada: actívala antes de abrirle sucursales.");
        }

        $sucursal->setRelation('empresa', $empresa);
        $sincronizada = $this->llevarAApi($sucursal, nueva: true);
        $this->guardar->ejecutar($actor, $sucursal, $datos, AccionAuditada::SucursalCreada, $sucursal->nombre);

        return $sincronizada;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return bool Si la API confirmó el cambio.
     */
    public function actualizar(User $actor, Sucursal $sucursal, array $datos): bool
    {
        $antes = $sucursal->replicate();
        $antes->setRelation('empresa', $sucursal->empresa);
        $sucursal->fill($datos);
        $this->comprobar($antes, $sucursal);

        // En otra empresa es un local nuevo de otra cuenta.
        $otraEmpresa = $antes->empresa_id !== $sucursal->empresa_id;
        $sincronizada = $this->llevarAApi($sucursal, nueva: $otraEmpresa, codAnterior: $otraEmpresa ? null : $antes->cod_local);
        $sucursal->discardChanges();
        $this->guardar->ejecutar($actor, $sucursal, $datos, AccionAuditada::SucursalActualizada, (string) $datos['nombre']);

        return $sincronizada;
    }

    /**
     * Solo si nunca se usó. La caja que nace con ella se va con ella si nunca
     * se abrió. En la API se elimina primero; ella la rechaza si es la
     * principal o tiene series.
     */
    public function eliminar(User $actor, Sucursal $sucursal): void
    {
        $usos = Dependencias::de('sucursales', $sucursal->id, ignorar: ['sucursal_user', 'users', 'cajas']);

        if (SesionCaja::query()->whereHas('caja', fn ($caja) => $caja->where('sucursal_id', $sucursal->id))->exists()) {
            $usos[] = 'cajas';
        }

        if ($usos !== []) {
            $nombres = array_map(fn (string $tabla): string => self::USOS[$tabla] ?? str_replace('_', ' ', $tabla), $usos);

            throw new ConfiguracionInvalida("{$sucursal->nombre} ya tiene ".implode(', ', $nombres).'. Para conservar su historia no se elimina: desactívala.');
        }

        if ($sucursal->activa && ! Sucursal::query()->where('activa', true)->whereKeyNot($sucursal->id)->exists()) {
            throw new ConfiguracionInvalida('Es la única sucursal activa: no se puede eliminar.');
        }

        $conexion = $this->cuenta->verificada($sucursal->empresa);
        $enApi = $conexion === null ? null : $this->enApi($conexion, $sucursal->cod_local);

        if ($conexion !== null && $enApi !== null) {
            $this->api->eliminarSucursal($conexion, $enApi);
        }

        DB::transaction(function () use ($actor, $sucursal): void {
            DB::table('sucursal_user')->where('sucursal_id', $sucursal->id)->delete();
            Caja::query()->where('sucursal_id', $sucursal->id)->delete();
            $this->auditor->registrar(AccionAuditada::SucursalEliminada, $actor, $sucursal, $sucursal->nombre, antes: $sucursal->only(['empresa_id', 'cod_local', 'direccion']));
            $sucursal->delete();
        });
    }

    private function comprobar(Sucursal $antes, Sucursal $despues): void
    {
        $historia = fn (): bool => $antes->exists
            && (DB::table('series')->where('sucursal_id', $antes->id)->exists() || DB::table('comprobantes')->where('sucursal_id', $antes->id)->exists());

        if ($antes->empresa_id !== $despues->empresa_id && $historia()) {
            throw new ConfiguracionInvalida("{$antes->nombre} ya tiene series o comprobantes con el RUC de su empresa: no se puede pasar a otra.");
        }

        if ($antes->esPrincipal() && $antes->empresa_id === $despues->empresa_id && ($despues->cod_local !== Sucursal::COD_PRINCIPAL || ! $despues->activa) && $antes->empresa->activa) {
            throw new ConfiguracionInvalida('La sucursal principal conserva el código 0000 y no se desactiva mientras su empresa esté activa.');
        }

        if ($antes->cod_local !== $despues->cod_local && $historia()) {
            throw new ConfiguracionInvalida("{$antes->nombre} ya tiene series o comprobantes con el código {$antes->cod_local}: no se puede cambiar.");
        }

        if ($despues->activa && ! $antes->activa) {
            $empresa = Empresa::query()->findOrFail($despues->empresa_id);

            if (! $empresa->activa) {
                throw new ConfiguracionInvalida("{$empresa->nombre()} está desactivada: actívala antes que a sus sucursales.");
            }
        }

        if (! $despues->activa && $antes->activa) {
            if (! Sucursal::query()->where('activa', true)->whereKeyNot($antes->id)->exists()) {
                throw new ConfiguracionInvalida('Es la única sucursal activa: no se puede desactivar.');
            }

            if (SesionCaja::query()->whereNull('cerrada_at')->whereHas('caja', fn ($caja) => $caja->where('sucursal_id', $antes->id))->exists()) {
                throw new ConfiguracionInvalida("Hay cajas abiertas en {$antes->nombre}. Ciérralas antes de desactivarla.");
            }
        }

        $empresaNueva = Empresa::query()->findOrFail($despues->empresa_id);

        if ($antes->empresa_id !== $despues->empresa_id && ! $empresaNueva->activa) {
            throw new ConfiguracionInvalida("{$empresaNueva->nombre()} está desactivada: no puede recibir sucursales.");
        }

        $despues->setRelation('empresa', $empresaNueva);
    }

    /**
     * Crea o actualiza el local en la cuenta de la empresa, si ya está verificada.
     *
     * @return bool Si la API confirmó.
     */
    private function llevarAApi(Sucursal $sucursal, bool $nueva = false, ?string $codAnterior = null): bool
    {
        $empresa = $sucursal->empresa;
        $conexion = $this->cuenta->verificada($empresa);

        if ($conexion === null) {
            return false;
        }

        $this->cuenta->datos($conexion, $empresa);
        $id = $this->enApi($conexion, $nueva ? $sucursal->cod_local : ($codAnterior ?? $sucursal->cod_local));

        if ($id === null) {
            // Desactivada y sin local en la API: no hace falta crearla.
            if ($sucursal->activa) {
                $this->api->crearSucursal($conexion, $sucursal);
            }

            return true;
        }

        if (! $nueva && $codAnterior !== null && $codAnterior !== $sucursal->cod_local) {
            throw new ConfiguracionInvalida("En la API el local {$codAnterior} ya existe y su código no se puede cambiar. Crea una sucursal nueva con el otro código.");
        }

        $this->api->actualizarSucursal($conexion, $id, array_filter([
            'nombre' => $sucursal->nombre,
            'direccion' => $sucursal->direccion,
            'ubigeo' => $sucursal->ubigeo,
            'telefono' => $sucursal->telefono === null ? null : Str::limit($sucursal->telefono, 20, ''),
        ], filled(...)) + ['activo' => $sucursal->activa]);

        return true;
    }

    /** El id que la API le dio al local con ese código, si lo tiene. */
    private function enApi(ConexionFacturacion $conexion, string $codLocal): ?int
    {
        foreach ($this->api->sucursales($conexion) as $local) {
            if (is_array($local) && ($local['cod_local'] ?? null) === $codLocal && is_int($local['id'] ?? null)) {
                return $local['id'];
            }
        }

        return null;
    }
}
