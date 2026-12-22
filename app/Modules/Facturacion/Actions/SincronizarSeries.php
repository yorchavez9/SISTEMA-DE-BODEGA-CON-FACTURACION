<?php

namespace App\Modules\Facturacion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;

/**
 * Registra en la API las series activas y sus sucursales. La API deduce el
 * local de emisión a partir de la serie, así que deben coincidir.
 */
class SincronizarSeries
{
    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly Auditor $auditor,
    ) {}

    /** @return int Series que la API ya conoce. */
    public function ejecutar(User $actor, Empresa $empresa): int
    {
        $conexion = $empresa->conexion;

        if ($conexion?->verificada_at === null) {
            throw new FallaDeFacturacion("Primero verifica la conexión de {$empresa->nombre()} con la API de facturación.");
        }

        $series = Serie::query()->with('sucursal')->where('empresa_id', $empresa->id)->where('entorno', $conexion->entorno)->where('activa', true)->orderBy('id')->get();

        if ($series->isEmpty()) {
            throw new FallaDeFacturacion("{$empresa->nombre()} no tiene series activas para {$conexion->entorno->etiqueta()}.");
        }

        $locales = array_column($this->api->sucursales($conexion), 'id', 'cod_local');
        $enApi = [];

        foreach ($this->api->series($conexion) as $fila) {
            if (is_array($fila)) {
                $enApi[($fila['tipo_documento'] ?? '').($fila['serie'] ?? '')] = $fila;
            }
        }

        foreach ($series as $serie) {
            $existente = $enApi[$serie->tipo_comprobante->value.$serie->serie] ?? null;

            if ($existente === null) {
                $locales[$serie->sucursal->cod_local] ??= $this->crearLocal($conexion, $serie->sucursal);
                $this->api->crearSerie($conexion, $serie, $locales[$serie->sucursal->cod_local]);
            } else {
                $this->comparar($conexion, $serie, $existente);
            }

            $serie->forceFill(['sincronizada_at' => now()])->save();
        }

        $this->auditor->registrar(AccionAuditada::SeriesSincronizadas, $actor, despues: ['series' => $series->pluck('serie')->all()]);

        return $series->count();
    }

    private function crearLocal(ConexionFacturacion $conexion, Sucursal $sucursal): int
    {
        if ($sucursal->direccion === null || $sucursal->ubigeo === null) {
            throw new FallaDeFacturacion("Completa la dirección y el ubigeo de {$sucursal->nombre} antes de enviar sus series.");
        }

        $id = $this->api->crearSucursal($conexion, $sucursal)['id'] ?? null;

        return is_int($id) ? $id : throw new FallaDeFacturacion("La API no confirmó la sucursal {$sucursal->nombre}.");
    }

    /**
     * La API ya tiene la serie: debe estar en el mismo local, activa y sin
     * números que este sistema no conozca.
     *
     * @param  array<array-key, mixed>  $existente
     */
    private function comparar(ConexionFacturacion $conexion, Serie $serie, array $existente): void
    {
        $local = data_get($existente, 'sucursal.cod_local');
        $ultimo = data_get($existente, 'correlativo');

        if ($local !== $serie->sucursal->cod_local) {
            throw new FallaDeFacturacion("En la API, la serie {$serie->serie} pertenece a otra sucursal. Usa una serie distinta o corrígela allí.");
        }

        if (is_numeric($ultimo) && (int) $ultimo > $serie->ultimo_correlativo) {
            throw new FallaDeFacturacion("En la API, la serie {$serie->serie} ya va por el número {$ultimo}. Escribe ese último número aquí, o usa una serie nueva.");
        }

        $cambios = array_filter([
            'activo' => data_get($existente, 'activo') === false ? true : null,
            'correlativo' => is_numeric($ultimo) && (int) $ultimo < $serie->ultimo_correlativo ? $serie->ultimo_correlativo : null,
        ], fn ($valor): bool => $valor !== null);

        if ($cambios !== [] && is_int($existente['id'] ?? null)) {
            $this->api->actualizarSerie($conexion, $existente['id'], $cambios);
        }
    }
}
