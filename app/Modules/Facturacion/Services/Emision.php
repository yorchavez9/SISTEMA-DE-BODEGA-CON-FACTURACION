<?php

namespace App\Modules\Facturacion\Services;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;

/**
 * Qué puede emitir una sucursal: hace falta la conexión verificada, el régimen y
 * el IGV confirmados por la API, y una serie que ella conozca.
 */
class Emision
{
    public function disponible(Sucursal $sucursal, TipoComprobante $tipo): bool
    {
        return $this->serie($sucursal, $tipo) !== null;
    }

    /** @param  string  $letra  Las notas llevan la inicial del comprobante que modifican. */
    public function serie(Sucursal $sucursal, TipoComprobante $tipo, string $letra = ''): ?Serie
    {
        $conexion = ConexionFacturacion::actual();

        if ($conexion?->verificada_at === null || Empresa::actual()->sincronizada_at === null) {
            return null;
        }

        return Serie::query()
            ->where('sucursal_id', $sucursal->id)
            ->where('tipo_comprobante', $tipo)
            ->where('entorno', $conexion->entorno)
            ->where('activa', true)
            ->whereNotNull('sincronizada_at')
            ->when($letra !== '', fn ($consulta) => $consulta->where('serie', 'like', $letra.'%'))
            ->orderBy('id')
            ->first();
    }
}
