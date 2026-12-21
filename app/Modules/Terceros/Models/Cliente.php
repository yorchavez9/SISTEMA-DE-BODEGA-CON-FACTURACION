<?php

namespace App\Modules\Terceros\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string|null $direccion
 * @property string|null $email
 * @property string $limite_credito Cero: no se le fía.
 */
#[Fillable(['tipo_doc', 'num_doc', 'nombre', 'direccion', 'telefono', 'email', 'limite_credito', 'activo'])]
class Cliente extends Tercero
{
    protected $table = 'clientes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [...parent::casts(), 'limite_credito' => 'decimal:2'];
    }
}
