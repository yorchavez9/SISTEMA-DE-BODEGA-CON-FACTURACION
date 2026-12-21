<?php

namespace App\Modules\Configuracion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Preferencias que no necesitan columnas propias.
 *
 * @property int $id
 * @property string $clave
 * @property array<string, mixed> $valor
 */
#[Fillable(['clave', 'valor'])]
class Configuracion extends Model
{
    public const string IMPRESION = 'impresion';

    public const string VENTAS = 'ventas';

    protected $table = 'configuraciones';

    /** @return array{ancho_mm: int, mensaje: string, automatica: bool} */
    public static function impresion(): array
    {
        $guardado = self::query()->where('clave', self::IMPRESION)->first()->valor ?? [];

        return [
            'ancho_mm' => (int) ($guardado['ancho_mm'] ?? 80),
            'mensaje' => (string) ($guardado['mensaje'] ?? 'Gracias por su compra'),
            'automatica' => (bool) ($guardado['automatica'] ?? false),
        ];
    }

    /** Porcentaje máximo de descuento por producto, para todos los usuarios. */
    public static function descuentoMaximo(): string
    {
        $guardado = self::query()->where('clave', self::VENTAS)->first()->valor ?? [];

        return (string) ($guardado['descuento_maximo'] ?? '10');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'array'];
    }
}
