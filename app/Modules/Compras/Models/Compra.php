<?php

namespace App\Modules\Compras\Models;

use App\Models\User;
use App\Modules\Compras\Enums\ComprobanteCompra;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Terceros\Models\Proveedor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $proveedor_id
 * @property int $sucursal_id
 * @property int $user_id
 * @property ComprobanteCompra $tipo_comprobante
 * @property string|null $serie
 * @property string|null $numero
 * @property CarbonImmutable $fecha
 * @property CondicionPago $condicion
 * @property CarbonImmutable|null $vence_el
 * @property string $igv_tasa
 * @property bool $importes_con_igv
 * @property bool $credito_fiscal El IGV se recupera y no forma parte del costo.
 * @property string $subtotal
 * @property string $impuestos
 * @property string $total
 * @property string $saldo Lo que falta pagar.
 * @property bool|null $vigente Nulo si está anulada.
 * @property CarbonImmutable|null $anulada_at
 * @property string|null $motivo_anulacion
 * @property-read Proveedor $proveedor
 * @property-read Sucursal $sucursal
 * @property-read User $usuario
 */
#[Fillable([
    'proveedor_id', 'sucursal_id', 'user_id', 'tipo_comprobante', 'serie', 'numero', 'fecha', 'condicion', 'vence_el',
    'igv_tasa', 'importes_con_igv', 'credito_fiscal', 'subtotal', 'impuestos', 'total', 'saldo',
])]
class Compra extends Model
{
    protected $table = 'compras';

    /** @return BelongsTo<Proveedor, $this> */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<CompraDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    /** @return HasMany<PagoProveedor, $this> */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoProveedor::class);
    }

    public function documento(): string
    {
        return $this->tipo_comprobante === ComprobanteCompra::Ninguno
            ? "Compra N.º {$this->id}"
            : "{$this->tipo_comprobante->etiqueta()} {$this->serie}-{$this->numero}";
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo_comprobante' => ComprobanteCompra::class,
            'condicion' => CondicionPago::class,
            'fecha' => 'immutable_date',
            'vence_el' => 'immutable_date',
            'igv_tasa' => 'decimal:2',
            'importes_con_igv' => 'boolean',
            'credito_fiscal' => 'boolean',
            'subtotal' => 'decimal:2',
            'impuestos' => 'decimal:2',
            'total' => 'decimal:2',
            'saldo' => 'decimal:2',
            'vigente' => 'boolean',
            'anulada_at' => 'immutable_datetime',
        ];
    }
}
