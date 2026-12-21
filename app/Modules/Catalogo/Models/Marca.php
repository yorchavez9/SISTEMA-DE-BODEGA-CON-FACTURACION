<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 */
#[Fillable(['nombre'])]
class Marca extends Model
{
    protected $table = 'marcas';
}
