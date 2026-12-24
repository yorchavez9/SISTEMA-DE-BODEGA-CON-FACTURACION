<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Enums\ModoEnvioBoletas;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Support\Dinero;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $uuid Lo crea el carrito: impide cobrarlo dos veces.
 * @property bool $es_deuda_anterior Lo que ya debía el cliente al empezar a usar el sistema: se cobra, pero no es una venta.
 * @property int $sucursal_id
 * @property int|null $sesion_caja_id Solo falta en las deudas anteriores.
 * @property int|null $cliente_id
 * @property int $user_id
 * @property DocumentoVenta $tipo_documento
 * @property ModoEnvioBoletas|null $modo_envio Solo en boletas.
 * @property string $igv_tasa
 * @property string $subtotal
 * @property string $descuento
 * @property string $impuestos
 * @property string $icbper
 * @property string $total
 * @property string $redondeo Lo que se dejó de cobrar en efectivo. No altera el total.
 * @property string $saldo Lo que falta pagar.
 * @property string $devuelto
 * @property CarbonImmutable|null $vence_el Solo si se fió.
 * @property array{codigo: string, porcentaje: string, monto: string, cuenta: string}|null $detraccion La que lleva la factura.
 * @property CarbonImmutable $created_at
 * @property-read Sucursal $sucursal
 * @property-read SesionCaja|null $sesion
 * @property-read Cliente|null $cliente
 * @property-read User $usuario
 * @property-read Comprobante|null $comprobante
 */
#[Fillable([
    'uuid', 'sucursal_id', 'sesion_caja_id', 'cliente_id', 'user_id', 'tipo_documento', 'modo_envio', 'igv_tasa',
    'subtotal', 'descuento', 'impuestos', 'icbper', 'total', 'redondeo', 'saldo', 'devuelto', 'vence_el', 'detraccion',
])]
class Venta extends Model
{
    protected $table = 'ventas';

    /** @var array<string, mixed> */
    protected $attributes = ['devuelto' => '0.00', 'es_deuda_anterior' => false];

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<SesionCaja, $this> */
    public function sesion(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<VentaDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class);
    }

    /** @return HasMany<VentaPago, $this> */
    public function pagos(): HasMany
    {
        return $this->hasMany(VentaPago::class);
    }

    /** @return HasMany<Abono, $this> */
    public function abonos(): HasMany
    {
        return $this->hasMany(Abono::class);
    }

    /** @return HasMany<Devolucion, $this> */
    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class);
    }

    /**
     * La boleta o factura de la venta; las notas de crédito cuelgan de ella.
     *
     * @return HasOne<Comprobante, $this>
     */
    public function comprobante(): HasOne
    {
        return $this->hasOne(Comprobante::class)->whereNull('devolucion_id');
    }

    /** @return HasMany<Comprobante, $this> */
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    /** @return HasMany<GuiaRemision, $this> Guías del reparto al cliente. */
    public function guias(): HasMany
    {
        return $this->hasMany(GuiaRemision::class);
    }

    public function nombre(): string
    {
        return ($this->es_deuda_anterior ? 'Deuda anterior' : 'Venta')." N.º {$this->id}";
    }

    /** Lo que quedó a crédito al vender, antes de abonos y devoluciones. */
    public function fiado(): Dinero
    {
        return $this->pagos->reduce(
            fn (Dinero $resta, VentaPago $pago): Dinero => $resta->restar(Dinero::de($pago->monto)),
            Dinero::de($this->total)->restar(Dinero::de($this->redondeo)),
        );
    }

    public function estado(): string
    {
        return match (true) {
            Dinero::de($this->devuelto)->esCero() => Dinero::de($this->saldo)->esCero() ? 'pagada' : 'fiada',
            Dinero::de($this->devuelto)->esIgualA(Dinero::de($this->total)) => $this->es_deuda_anterior ? 'anulada' : 'devuelta',
            default => 'devuelta_parcial',
        };
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'es_deuda_anterior' => 'boolean',
            'tipo_documento' => DocumentoVenta::class,
            'modo_envio' => ModoEnvioBoletas::class,
            'igv_tasa' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'impuestos' => 'decimal:2',
            'icbper' => 'decimal:2',
            'total' => 'decimal:2',
            'redondeo' => 'decimal:2',
            'saldo' => 'decimal:2',
            'devuelto' => 'decimal:2',
            'vence_el' => 'immutable_date',
            'detraccion' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
