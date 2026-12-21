<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $producto_id
 * @property int|null $presentacion_id
 * @property string $codigo
 */
#[Fillable(['producto_id', 'presentacion_id', 'codigo'])]
class CodigoBarras extends Model
{
    protected $table = 'producto_codigos';
}
