<?php

namespace App\Modules\Facturacion\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoTramite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Envío agrupado de las boletas de un día, de todas las sucursales.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int|null $user_id Nulo si lo generó el sistema.
 * @property Entorno $entorno
 * @property CarbonImmutable $fecha_resumen
 * @property string $clave
 * @property int|null $api_id
 * @property string|null $identificador
 * @property EstadoTramite $estado
 * @property string|null $mensaje
 * @property CarbonImmutable $created_at
 * @property-read User|null $usuario
 * @property-read Empresa $empresa
 */
#[Fillable(['empresa_id', 'user_id', 'entorno', 'fecha_resumen', 'clave', 'api_id', 'identificador', 'estado', 'mensaje', 'intentos', 'proximo_intento_at'])]
class ResumenDiario extends Model
{
    use SeProcesaPorPasos;

    protected $table = 'resumenes_diarios';

    /**
     * Lo que corresponde a una conexión: su empresa y su entorno.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeDeConexion(Builder $consulta, ConexionFacturacion $conexion): void
    {
        $consulta->where($this->qualifyColumn('empresa_id'), $conexion->empresa_id)->where($this->qualifyColumn('entorno'), $conexion->entorno);
    }

    /** @return HasMany<Comprobante, $this> */
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class, 'resumen_id');
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enCurso(): bool
    {
        return in_array($this->estado, EstadoTramite::abiertos(), true);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entorno' => Entorno::class,
            'fecha_resumen' => 'immutable_date',
            'estado' => EstadoTramite::class,
            'proximo_intento_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
