<?php

namespace App\Modules\Facturacion\Models;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Support\Credencial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * La cuenta de una empresa en la API de facturación: una por empresa, o ninguna.
 *
 * @property int $id
 * @property int $empresa_id
 * @property string $base_url
 * @property string $api_key
 * @property string $api_secret
 * @property Entorno $entorno
 * @property CarbonImmutable|null $verificada_at Nula si nunca respondió con el RUC de la empresa.
 * @property CarbonImmutable|null $pausada_at La API rechazó el acceso: los envíos esperan.
 * @property string|null $pausa_motivo
 * @property-read Empresa $empresa
 */
#[Fillable(['empresa_id', 'base_url', 'api_key', 'api_secret', 'entorno'])]
#[Hidden(['api_key', 'api_secret'])]
class ConexionFacturacion extends Model
{
    protected $table = 'conexiones_facturacion';

    /** La cuenta de una empresa en la API, si la tiene y no se desconectó. */
    public static function deEmpresa(int $empresa): ?self
    {
        $conexion = self::query()->where('empresa_id', $empresa)->first();

        return $conexion?->desconectada() ? null : $conexion;
    }

    /**
     * Deja solo los comprobantes del entorno en que trabaja hoy la empresa de
     * cada uno: los de prueba no se mezclan con los reales.
     *
     * @param  string  $tabla  Nombre o alias de la tabla de comprobantes en la consulta.
     */
    public static function vigentes(QueryBuilder $consulta, string $tabla = 'comprobantes'): QueryBuilder
    {
        return $consulta->whereExists(fn (QueryBuilder $conexion) => $conexion
            ->selectRaw('1')
            ->from('conexiones_facturacion AS cf')
            ->whereColumn('cf.empresa_id', "{$tabla}.empresa_id")
            ->whereColumn('cf.entorno', "{$tabla}.entorno"));
    }

    /**
     * Alguna de las sucursales emite en el entorno de pruebas.
     *
     * @param  list<int>  $sucursales
     */
    public static function enPruebas(array $sucursales): bool
    {
        return self::query()
            ->where('entorno', Entorno::Beta)
            ->whereIn('empresa_id', Sucursal::query()->whereKey($sucursales)->select('empresa_id'))
            ->exists();
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * Se desconectó a propósito: se borraron sus credenciales. Se conserva la
     * fila para que su historia siga en los reportes con el entorno en que emitió.
     */
    public function desconectada(): bool
    {
        return $this->api_key === '' && $this->api_secret === '';
    }

    /** Acepta envíos ahora. Una pausa dura una hora; al volver a probar la conexión termina antes. */
    public function puedeEnviar(): bool
    {
        return $this->verificada_at !== null && ! $this->pausada_at?->isAfter(now()->subHour());
    }

    public function pausar(string $motivo): void
    {
        $this->forceFill(['pausada_at' => now(), 'pausa_motivo' => Str::limit($motivo, 250, '')])->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'api_key' => Credencial::class,
            'api_secret' => Credencial::class,
            'entorno' => Entorno::class,
            'verificada_at' => 'immutable_datetime',
            'pausada_at' => 'immutable_datetime',
        ];
    }
}
