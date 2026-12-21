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

    public const string AVISOS = 'avisos';

    /** Marcas que el mensaje de cobro reemplaza con los datos de cada cliente. */
    public const array MARCAS_COBRO = ['{cliente}', '{negocio}', '{deuda}', '{vencido}', '{detalle}'];

    public const string MENSAJE_COBRO = "Hola, {cliente}. Le saludamos de {negocio}.\nLe recordamos que tiene un saldo pendiente de {deuda}{vencido}.\n\n{detalle}\n\nPuede acercarse a pagar cuando le sea posible. ¡Gracias por su preferencia!";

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

    /**
     * Plazos y mensaje para fiados y vencimientos.
     *
     * @return array{dias_fiado: int, dias_por_vencer: int, mensaje_cobro: string}
     */
    public static function avisos(): array
    {
        $guardado = self::query()->where('clave', self::AVISOS)->first()->valor ?? [];

        return [
            // Vencimiento que se propone al fiar.
            'dias_fiado' => (int) ($guardado['dias_fiado'] ?? 30),
            // Un lote se avisa "por vencer" desde estos días antes de su fecha.
            'dias_por_vencer' => (int) ($guardado['dias_por_vencer'] ?? 30),
            'mensaje_cobro' => (string) ($guardado['mensaje_cobro'] ?? self::MENSAJE_COBRO),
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
