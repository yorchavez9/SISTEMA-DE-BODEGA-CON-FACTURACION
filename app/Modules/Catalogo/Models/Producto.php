<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoStock;
use App\Support\Cantidad;
use App\Support\Dinero;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $codigo_interno Se genera si no se indica.
 * @property string $nombre
 * @property string|null $imagen_path Foto reducida en el disco local.
 * @property int|null $categoria_id
 * @property int|null $marca_id
 * @property int $unidad_id
 * @property AfectacionIgv $tip_afe_igv
 * @property bool $afecto_icbper
 * @property string|null $detraccion_codigo Bien sujeto a detracción (catálogo 54).
 * @property string|null $detraccion_porcentaje
 * @property string $precio_venta Por unidad base, con impuestos incluidos.
 * @property bool $es_servicio
 * @property bool $controla_vencimiento Sus entradas registran fecha de vencimiento.
 * @property bool $activo
 * @property-read Categoria|null $categoria
 * @property-read Marca|null $marca
 * @property-read UnidadMedida $unidad
 * @property-read Collection<int, PrecioCantidad> $escalas
 * @property-read int|null $precios_sucursal_count
 */
#[Fillable([
    'codigo_interno', 'nombre', 'categoria_id', 'marca_id', 'unidad_id', 'tip_afe_igv', 'afecto_icbper',
    'detraccion_codigo', 'detraccion_porcentaje', 'precio_venta', 'es_servicio', 'controla_vencimiento', 'activo',
])]
class Producto extends Model
{
    protected $table = 'productos';

    /** Dirección de la foto; cambia con cada foto nueva para que el navegador no muestre la anterior. */
    public function urlImagen(): ?string
    {
        return $this->imagen_path === null ? null : route('productos.imagen', ['producto' => $this->id, 'v' => substr(md5($this->imagen_path), 0, 8)], absolute: false);
    }

    /** @return BelongsTo<Categoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /** @return BelongsTo<Marca, $this> */
    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    /** @return HasMany<Presentacion, $this> */
    public function presentaciones(): HasMany
    {
        return $this->hasMany(Presentacion::class);
    }

    /** @return HasMany<CodigoBarras, $this> */
    public function codigos(): HasMany
    {
        return $this->hasMany(CodigoBarras::class);
    }

    /** @return HasMany<PrecioCantidad, $this> */
    public function escalas(): HasMany
    {
        return $this->hasMany(PrecioCantidad::class)->orderBy('desde');
    }

    /** @return HasMany<PrecioSucursal, $this> */
    public function preciosSucursal(): HasMany
    {
        return $this->hasMany(PrecioSucursal::class);
    }

    /**
     * Los tramos que abaratan el precio normal. Con el precio de una sucursal
     * más bajo, los tramos que ya no rebajan nada dejan de aplicar.
     *
     * @return Collection<int, PrecioCantidad>
     */
    public function escalasVigentes(): Collection
    {
        // Sin guardar todavía no tiene tramos: no hay nada que consultar.
        if (! $this->exists) {
            return new Collection;
        }

        $normal = Dinero::de($this->precio_venta);

        return $this->escalas->filter(fn (PrecioCantidad $escala): bool => $normal->esMayorQue(Dinero::de($escala->precio)))->values();
    }

    /**
     * Precio por unidad base para esa cantidad en una línea: el del tramo más
     * alto que alcanza, o el normal. El carrito aplica la misma regla.
     */
    public function precioPara(Cantidad $cantidad): string
    {
        return $this->escalasVigentes()
            ->filter(fn (PrecioCantidad $escala): bool => ! Cantidad::de($escala->desde)->esMayorQue($cantidad))
            ->sortByDesc(fn (PrecioCantidad $escala): string => $escala->desde)
            ->first()->precio ?? $this->precio_venta;
    }

    /** @return HasMany<Existencia, $this> */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class);
    }

    public function tieneMovimientos(): bool
    {
        return MovimientoStock::query()->where('producto_id', $this->id)->exists();
    }

    /**
     * Por parte del nombre, o por código interno o de barras exacto.
     *
     * @param  Builder<$this>  $consulta
     */
    #[Scope]
    protected function buscar(Builder $consulta, string $texto): void
    {
        if ($texto === '') {
            return;
        }

        $consulta->where(fn (Builder $grupo) => $grupo
            ->where('productos.nombre', 'like', '%'.addcslashes($texto, '%_\\').'%')
            ->orWhere('productos.codigo_interno', $texto)
            ->orWhereHas('codigos', fn (Builder $codigos) => $codigos->where('codigo', $texto)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tip_afe_igv' => AfectacionIgv::class,
            'afecto_icbper' => 'boolean',
            'detraccion_porcentaje' => 'decimal:2',
            'precio_venta' => 'decimal:2',
            'es_servicio' => 'boolean',
            'controla_vencimiento' => 'boolean',
            'activo' => 'boolean',
        ];
    }
}
