<?php

namespace App\Modules\Terceros\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string|null $contacto
 */
#[Fillable(['tipo_doc', 'num_doc', 'nombre', 'contacto', 'telefono', 'activo'])]
class Proveedor extends Tercero
{
    protected $table = 'proveedores';
}
