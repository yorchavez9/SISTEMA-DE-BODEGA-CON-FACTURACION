<?php

namespace App\Modules\Facturacion\Models;

use App\Models\User;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Boleta, factura o nota de crédito. El número se reserva aquí y no cambia:
 * repetir un envío nunca crea otro comprobante.
 *
 * @property int $id
 * @property int $empresa_id Emisora: la de la sucursal al emitir.
 * @property int $sucursal_id
 * @property int $venta_id
 * @property int|null $devolucion_id Solo en notas de crédito.
 * @property int|null $comprobante_afectado_id
 * @property int|null $resumen_id
 * @property int $serie_id
 * @property TipoComprobante $tipo
 * @property ModoEnvioBoletas|null $modo_envio Solo en boletas.
 * @property Entorno $entorno
 * @property string $serie
 * @property int $correlativo
 * @property CarbonImmutable $fecha_emision
 * @property string $total
 * @property string|null $total_api El que calculó la API.
 * @property array<string, mixed> $payload
 * @property string $clave Idempotency-Key del envío.
 * @property int|null $api_id
 * @property EstadoComprobante $estado
 * @property string|null $codigo_sunat
 * @property string|null $mensaje
 * @property list<string>|null $observaciones Notas del CDR: SUNAT aceptó con observaciones.
 * @property array{xml?: bool, cdr?: bool}|null $archivos Los que la API ya tiene. Nulo si no lo informó.
 * @property CarbonImmutable|null $aceptado_at
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property CarbonImmutable $created_at
 * @property-read Sucursal $sucursal
 * @property-read Venta $venta
 * @property-read Devolucion|null $devolucion
 * @property-read self|null $afectado
 * @property-read ResumenDiario|null $resumen
 */
#[Fillable([
    'empresa_id', 'sucursal_id', 'venta_id', 'devolucion_id', 'comprobante_afectado_id', 'resumen_id', 'serie_id', 'tipo', 'modo_envio',
    'entorno', 'serie', 'correlativo', 'fecha_emision', 'total', 'total_api', 'payload', 'clave', 'api_id', 'estado',
    'codigo_sunat', 'mensaje', 'observaciones', 'archivos', 'intentos', 'proximo_intento_at', 'aceptado_at', 'xml_path', 'cdr_path',
])]
class Comprobante extends Model
{
    use SeProcesaPorPasos;

    protected $table = 'comprobantes';

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<Venta, $this> */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    /** @return BelongsTo<Devolucion, $this> */
    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(Devolucion::class);
    }

    /** @return BelongsTo<self, $this> */
    public function afectado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'comprobante_afectado_id');
    }

    /** @return BelongsTo<ResumenDiario, $this> */
    public function resumen(): BelongsTo
    {
        return $this->belongsTo(ResumenDiario::class, 'resumen_id');
    }

    /** @return HasMany<ComprobanteEvento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(ComprobanteEvento::class)->orderBy('id');
    }

    /** La empresa tiene comprobantes que todavía pueden llegar a la API. */
    public static function haySinRegistrar(int $empresa): bool
    {
        return self::query()->where('empresa_id', $empresa)->whereIn('estado', EstadoComprobante::sinRegistrar())->exists();
    }

    /**
     * Lo que corresponde a una conexión: su empresa y su entorno.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeDeConexion(Builder $consulta, ConexionFacturacion $conexion): void
    {
        $consulta->where($this->qualifyColumn('empresa_id'), $conexion->empresa_id)->where($this->qualifyColumn('entorno'), $conexion->entorno);
    }

    public function numero(): string
    {
        return $this->serie.'-'.str_pad((string) $this->correlativo, 8, '0', STR_PAD_LEFT);
    }

    public function nombre(): string
    {
        return "{$this->tipo->etiqueta()} {$this->numero()}";
    }

    /** Boleta registrada en la API que sigue esperando un resumen diario. */
    public function esperaResumen(): bool
    {
        return $this->modo_envio === ModoEnvioBoletas::Resumen
            && $this->estado === EstadoComprobante::Pendiente
            && $this->resumen_id === null;
    }

    /** @param  Builder<self>  $consulta */
    public function scopeEsperanResumen(Builder $consulta): void
    {
        $consulta->where('modo_envio', ModoEnvioBoletas::Resumen)
            ->where('estado', EstadoComprobante::Pendiente)
            ->whereNull('resumen_id');
    }

    /** La API ya puede entregar una representación impresa que valga para el cliente. */
    /**
     * Se puede entregar al cliente: SUNAT lo aceptó, o es una boleta del resumen
     * diario, que vale desde que se emite. Nunca uno rechazado, anulado o sin
     * confirmar.
     */
    public function compartible(): bool
    {
        return $this->tienePdf()
            && ($this->estado === EstadoComprobante::Aceptado || $this->modo_envio === ModoEnvioBoletas::Resumen);
    }

    /** Por qué todavía no se puede entregar; null si ya se puede. */
    public function motivoParaNoCompartir(): ?string
    {
        return match (true) {
            $this->compartible() => null,
            in_array($this->estado, [EstadoComprobante::Rechazado, EstadoComprobante::Anulando, EstadoComprobante::Anulado], true) => 'Un comprobante rechazado o anulado no se envía al cliente.',
            default => 'Se podrá enviar cuando SUNAT lo acepte.',
        };
    }

    public function tienePdf(): bool
    {
        return $this->api_id !== null
            && in_array($this->estado, [EstadoComprobante::Pendiente, EstadoComprobante::Enviado, EstadoComprobante::Aceptado], true);
    }

    /**
     * El XML existe desde que la API lo registra; el CDR, cuando SUNAT responde.
     * Sin el dato de la API solo se ofrecen los de un comprobante aceptado.
     *
     * @param  'xml'|'cdr'  $tipo
     */
    public function tieneArchivo(string $tipo): bool
    {
        if ($this->api_id === null) {
            return false;
        }

        return $this->archivos === null ? $this->estado === EstadoComprobante::Aceptado : ($this->archivos[$tipo] ?? false) === true;
    }

    /** @return list<string> */
    public function observacionesSunat(): array
    {
        return $this->estado === EstadoComprobante::Aceptado ? ($this->observaciones ?? []) : [];
    }

    /**
     * Estado ante SUNAT tal como lo entiende quien vende. Solo dice aceptado con la respuesta de SUNAT.
     *
     * @return array{clave: string, etiqueta: string, tono: 'exito'|'aviso'|'peligro'|'info'|'neutro'}
     */
    public function situacion(): array
    {
        [$clave, $etiqueta, $tono] = match (true) {
            $this->estado === EstadoComprobante::Aceptado && $this->observacionesSunat() !== [] => ['observado', 'Aceptado con observaciones', 'aviso'],
            $this->estado === EstadoComprobante::Aceptado => ['aceptado', 'Aceptado', 'exito'],
            $this->esperaResumen() => ['resumen', 'Pendiente de resumen diario', 'neutro'],
            $this->modo_envio === ModoEnvioBoletas::Resumen && $this->estado === EstadoComprobante::Pendiente => ['procesando', 'En el resumen diario', 'info'],
            $this->estado === EstadoComprobante::Incierto,
            $this->estado === EstadoComprobante::PorEmitir && $this->mensaje !== null => ['comunicacion', 'Error de comunicación', 'aviso'],
            in_array($this->estado, [EstadoComprobante::PorEmitir, EstadoComprobante::Pendiente], true) => ['pendiente', 'Pendiente de envío', 'neutro'],
            in_array($this->estado, [EstadoComprobante::Emitiendo, EstadoComprobante::Enviado], true) => ['procesando', 'En procesamiento', 'info'],
            $this->estado === EstadoComprobante::Rechazado => ['rechazado', 'Rechazado', 'peligro'],
            $this->estado === EstadoComprobante::ErrorDatos => ['datos', 'Datos por corregir', 'peligro'],
            $this->estado === EstadoComprobante::Anulando => ['procesando', 'Anulándose', 'info'],
            default => ['anulado', 'Anulado', 'neutro'],
        };

        return ['clave' => $clave, 'etiqueta' => $etiqueta, 'tono' => $tono];
    }

    public function totalDistinto(): bool
    {
        return $this->total_api !== null && ! Dinero::de($this->total_api)->esIgualA(Dinero::de($this->total));
    }

    /**
     * Cambia el estado y lo anota en la línea de tiempo, si algo cambió.
     *
     * @param  array<string, mixed>  $cambios
     */
    public function pasarA(EstadoComprobante $estado, ?string $mensaje = null, array $cambios = [], ?User $usuario = null): void
    {
        $anterior = $this->eventos()->reorder()->latest('id')->first();

        $this->fill([...$cambios, 'estado' => $estado, 'mensaje' => $mensaje])->save();

        if ($usuario !== null || $anterior === null || $anterior->estado !== $estado || $anterior->mensaje !== $mensaje) {
            $this->eventos()->create(['estado' => $estado, 'mensaje' => $mensaje, 'user_id' => $usuario?->id]);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoComprobante::class,
            'modo_envio' => ModoEnvioBoletas::class,
            'entorno' => Entorno::class,
            'fecha_emision' => 'immutable_date',
            'total' => 'decimal:2',
            'total_api' => 'decimal:2',
            'payload' => 'array',
            'observaciones' => 'array',
            'archivos' => 'array',
            'estado' => EstadoComprobante::class,
            'proximo_intento_at' => 'immutable_datetime',
            'aceptado_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
