<?php

namespace App\Modules\Terceros\Models;

use App\Modules\Terceros\Enums\TipoDocumento;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lo común a clientes y proveedores. El documento es opcional: un vecino al
 * que se fía o un puesto de mercado pueden no darlo.
 *
 * @property int $id
 * @property TipoDocumento|null $tipo_doc
 * @property string|null $num_doc
 * @property string $nombre
 * @property string|null $telefono
 * @property bool $activo
 */
abstract class Tercero extends Model
{
    /** @param  Builder<static>  $consulta */
    #[Scope]
    protected function buscar(Builder $consulta, string $texto): void
    {
        if ($texto === '') {
            return;
        }

        $texto = addcslashes($texto, '%_\\');

        $consulta->where(fn (Builder $grupo) => $grupo
            ->where('nombre', 'like', "%{$texto}%")
            ->orWhere('num_doc', 'like', "{$texto}%")
            ->orWhere('telefono', 'like', "%{$texto}%"));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tipo_doc' => TipoDocumento::class, 'activo' => 'boolean'];
    }
}
