<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $nombre
 * @property bool $activo
 * @property-read Categoria|null $padre
 */
#[Fillable(['parent_id', 'nombre', 'activo'])]
class Categoria extends Model
{
    protected $table = 'categorias';

    /** @return BelongsTo<Categoria, $this> */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Categoria, $this> */
    public function hijas(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function nombreCompleto(): string
    {
        return $this->padre ? "{$this->padre->nombre} › {$this->nombre}" : $this->nombre;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
