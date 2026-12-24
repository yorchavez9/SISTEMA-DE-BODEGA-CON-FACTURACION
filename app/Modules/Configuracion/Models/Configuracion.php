<?php

namespace App\Modules\Configuracion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    /** Etiquetas de la balanza: cómo leer su código de barras. */
    public const string BALANZA = 'balanza';

    /** Apagada: un código que empieza con 2 puede ser de un producto cualquiera. */
    public const array BALANZA_PREDETERMINADA = ['activa' => false, 'prefijo' => '20', 'digitos_plu' => 5, 'valor' => 'peso'];

    /** Nombre, logo e ícono del sistema: lo que se ve en el menú, el ingreso y la pestaña. */
    public const string MARCA = 'marca';

    /** Las imágenes de la marca: el logo del menú y el ícono de la pestaña. */
    public const array IMAGENES_MARCA = ['logo', 'icono'];

    /** Marcas que el mensaje de cobro reemplaza con los datos de cada cliente. */
    public const array MARCAS_COBRO = ['{cliente}', '{negocio}', '{deuda}', '{vencido}', '{detalle}'];

    public const string MENSAJE_COBRO = "Hola, {cliente}. Le saludamos de {negocio}.\nLe recordamos que tiene un saldo pendiente de {deuda}{vencido}.\n\n{detalle}\n\nPuede acercarse a pagar cuando le sea posible. ¡Gracias por su preferencia!";

    /** Lo que rige mientras no se guarde otra cosa; Configuración permite volver a ello. */
    public const array IMPRESION_PREDETERMINADA = ['ancho_mm' => 80, 'mensaje' => 'Gracias por su compra', 'automatica' => false];

    public const array AVISOS_PREDETERMINADOS = ['dias_fiado' => 30, 'dias_por_vencer' => 30, 'mensaje_cobro' => self::MENSAJE_COBRO];

    public const string DESCUENTO_MAXIMO_PREDETERMINADO = '10';

    /** Lo que un cajero saca de su caja en un solo egreso sin que lo haga un supervisor. */
    public const string EGRESO_MAXIMO_PREDETERMINADO = '50';

    protected $table = 'configuraciones';

    /** @return array{ancho_mm: int, mensaje: string, automatica: bool} */
    public static function impresion(): array
    {
        $guardado = self::query()->where('clave', self::IMPRESION)->first()->valor ?? [];

        return [
            'ancho_mm' => (int) ($guardado['ancho_mm'] ?? self::IMPRESION_PREDETERMINADA['ancho_mm']),
            'mensaje' => (string) ($guardado['mensaje'] ?? self::IMPRESION_PREDETERMINADA['mensaje']),
            'automatica' => (bool) ($guardado['automatica'] ?? self::IMPRESION_PREDETERMINADA['automatica']),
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
            'dias_fiado' => (int) ($guardado['dias_fiado'] ?? self::AVISOS_PREDETERMINADOS['dias_fiado']),
            // Un lote se avisa "por vencer" desde estos días antes de su fecha.
            'dias_por_vencer' => (int) ($guardado['dias_por_vencer'] ?? self::AVISOS_PREDETERMINADOS['dias_por_vencer']),
            'mensaje_cobro' => (string) ($guardado['mensaje_cobro'] ?? self::AVISOS_PREDETERMINADOS['mensaje_cobro']),
        ];
    }

    /** Monto máximo de un egreso de caja para quien no supervisa cajas. */
    public static function egresoMaximo(): string
    {
        $guardado = self::query()->where('clave', self::VENTAS)->first()->valor ?? [];

        return (string) ($guardado['egreso_maximo'] ?? self::EGRESO_MAXIMO_PREDETERMINADO);
    }

    /** @return array{activa: bool, prefijo: string, digitos_plu: int, valor: 'peso'|'precio'} */
    public static function balanza(): array
    {
        $guardado = self::query()->where('clave', self::BALANZA)->first()->valor ?? [];
        $ajustes = [...self::BALANZA_PREDETERMINADA, ...$guardado];

        return [
            'activa' => (bool) $ajustes['activa'],
            'prefijo' => (string) $ajustes['prefijo'],
            'digitos_plu' => (int) $ajustes['digitos_plu'],
            'valor' => $ajustes['valor'] === 'precio' ? 'precio' : 'peso',
        ];
    }

    /** Porcentaje máximo de descuento por producto, para todos los usuarios. */
    public static function descuentoMaximo(): string
    {
        $guardado = self::query()->where('clave', self::VENTAS)->first()->valor ?? [];

        return (string) ($guardado['descuento_maximo'] ?? self::DESCUENTO_MAXIMO_PREDETERMINADO);
    }

    /**
     * Se lee en cada página, así que vive en caché hasta que cambie.
     *
     * @return array{nombre: string, logo: string|null, icono: string|null, version: int}
     */
    public static function marca(): array
    {
        /** @var array{nombre: string, logo: string|null, icono: string|null, version: int} */
        return Cache::rememberForever('configuracion.marca', function (): array {
            $guardado = self::query()->where('clave', self::MARCA)->first()->valor ?? [];

            return [
                'nombre' => (string) ($guardado['nombre'] ?? self::nombrePredeterminado()),
                'logo' => isset($guardado['logo']) ? (string) $guardado['logo'] : null,
                'icono' => isset($guardado['icono']) ? (string) $guardado['icono'] : null,
                'version' => (int) ($guardado['version'] ?? 0),
            ];
        });
    }

    public static function nombrePredeterminado(): string
    {
        return (string) config('app.name');
    }

    /** Ruta en el disco privado del logo o del ícono, si se subió. */
    public static function imagenMarca(string $tipo): ?string
    {
        $marca = self::marca();

        return match ($tipo) {
            'logo' => $marca['logo'],
            'icono' => $marca['icono'],
            default => null,
        };
    }

    /** Dirección pública de una imagen de la marca; cambia con cada subida para que el navegador no muestre la anterior. */
    public static function urlMarca(string $tipo): ?string
    {
        return self::imagenMarca($tipo) === null ? null : route('marca.ver', ['tipo' => $tipo, 'v' => self::marca()['version']], absolute: false);
    }

    protected static function booted(): void
    {
        static::saved(function (self $configuracion): void {
            if ($configuracion->clave === self::MARCA) {
                // Tras confirmar: antes, otra visita podría volver a guardar en caché lo anterior.
                DB::afterCommit(fn () => Cache::forget('configuracion.marca'));
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'array'];
    }
}
