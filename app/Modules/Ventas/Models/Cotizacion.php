<?php

namespace App\Modules\Ventas\Models;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\EstadoCotizacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Presupuesto para un cliente. No mueve stock ni caja; al aceptarlo se carga
 * en el punto de venta con los precios de ese momento.
 *
 * @property int $id
 * @property int $sucursal_id
 * @property int $user_id
 * @property int|null $cliente_id
 * @property EstadoCotizacion $estado
 * @property CarbonImmutable $vence_el
 * @property string|null $nota
 * @property string $igv_tasa
 * @property string $subtotal
 * @property string $descuento
 * @property string $impuestos
 * @property string $icbper
 * @property string $total
 * @property int|null $venta_id
 * @property CarbonImmutable $created_at
 * @property-read Cliente|null $cliente
 * @property-read User $usuario
 * @property-read Sucursal $sucursal
 * @property-read Venta|null $venta
 * @property-read Collection<int, CotizacionDetalle> $detalles
 */
#[Fillable(['sucursal_id', 'user_id', 'cliente_id', 'estado', 'vence_el', 'nota', 'igv_tasa', 'subtotal', 'descuento', 'impuestos', 'icbper', 'total', 'venta_id'])]
class Cotizacion extends Model
{
    protected $table = 'cotizaciones';

    public function numero(): string
    {
        return 'COT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** Vigente y con fecha: se puede convertir en venta. */
    public function abierta(): bool
    {
        return $this->estado === EstadoCotizacion::Vigente && ! $this->vence_el->isBefore(today());
    }

    /** @return array{clave: string, etiqueta: string} */
    public function situacion(): array
    {
        return match (true) {
            $this->estado === EstadoCotizacion::Aceptada => ['clave' => 'aceptada', 'etiqueta' => 'Vendida'],
            $this->estado === EstadoCotizacion::Anulada => ['clave' => 'anulada', 'etiqueta' => 'Anulada'],
            $this->abierta() => ['clave' => 'vigente', 'etiqueta' => 'Vigente'],
            default => ['clave' => 'vencida', 'etiqueta' => 'Vencida'],
        };
    }

    /** @return HasMany<CotizacionDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(CotizacionDetalle::class);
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => EstadoCotizacion::class, 'vence_el' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
