<?php

namespace App\Modules\Inventario\Models;

use App\Models\User;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\EstadoConteo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $sucursal_id
 * @property int|null $categoria_id Nula: todo el inventario.
 * @property EstadoConteo $estado
 * @property string|null $nota
 * @property int $user_id
 * @property int|null $user_cierra_id Quien lo aplicó o canceló.
 * @property CarbonImmutable|null $cerrado_at
 * @property CarbonImmutable $created_at
 * @property-read Sucursal $sucursal
 * @property-read Categoria|null $categoria
 * @property-read User $usuario
 * @property-read User|null $cierra
 */
#[Fillable(['sucursal_id', 'categoria_id', 'estado', 'nota', 'user_id'])]
class Conteo extends Model
{
    protected $table = 'conteos';

    public function nombre(): string
    {
        return "Conteo N.º {$this->id}";
    }

    public function alcance(): string
    {
        return $this->categoria?->nombreCompleto() ?? 'Todo el inventario';
    }

    /**
     * Los productos que se cuentan: los mismos que muestra el inventario.
     *
     * @return Builder<Producto>
     */
    public function productos(): Builder
    {
        return Producto::query()
            ->leftJoin('existencias', fn ($union) => $union
                ->on('existencias.producto_id', 'productos.id')
                ->where('existencias.sucursal_id', $this->sucursal_id))
            ->where('productos.es_servicio', false)
            ->where(fn (Builder $grupo) => $grupo->where('productos.activo', true)->orWhere('existencias.cantidad', '>', 0))
            ->when($this->categoria_id !== null, fn (Builder $consulta) => $consulta->whereIn('productos.categoria_id', Categoria::query()
                ->where('id', $this->categoria_id)->orWhere('parent_id', $this->categoria_id)->select('id')));
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<Categoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cierra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_cierra_id');
    }

    /** @return HasMany<ConteoDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(ConteoDetalle::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoConteo::class,
            'cerrado_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
