<?php

namespace App\Modules\Ventas\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Lee la etiqueta que imprime la balanza: un EAN-13 de uso interno con el
 * prefijo elegido, el código del producto en la balanza (PLU), el peso en
 * gramos o el precio en céntimos, y el dígito de control.
 *
 * Ejemplo con prefijo 20, PLU de 5 dígitos y peso: 20 00012 01250 c
 * es el producto 00012 con 1.250 kg.
 */
final readonly class CodigoBalanza
{
    /** @param  'peso'|'precio'  $valor */
    public function __construct(
        public string $prefijo,
        public int $digitosPlu,
        public string $valor,
    ) {}

    /** @param  array{activa: bool, prefijo: string, digitos_plu: int, valor: 'peso'|'precio'}  $ajustes */
    public static function desde(array $ajustes): ?self
    {
        return $ajustes['activa'] ? new self($ajustes['prefijo'], $ajustes['digitos_plu'], $ajustes['valor']) : null;
    }

    /**
     * @return array{plu: string, valor: BigDecimal}|null Nulo si no es una etiqueta de la balanza.
     *                                                    El valor está en kilos o en soles.
     */
    public function leer(string $codigo): ?array
    {
        if (preg_match('/^\d{13}$/', $codigo) !== 1 || ! str_starts_with($codigo, $this->prefijo) || ! self::controlValido($codigo)) {
            return null;
        }

        $inicio = strlen($this->prefijo);
        $plu = substr($codigo, $inicio, $this->digitosPlu);
        $cifras = substr($codigo, $inicio + $this->digitosPlu, 12 - $inicio - $this->digitosPlu);
        $valor = BigDecimal::of($cifras)->dividedBy($this->valor === 'peso' ? 1000 : 100, $this->valor === 'peso' ? 3 : 2, RoundingMode::Unnecessary);

        return $valor->isZero() ? null : ['plu' => $plu, 'valor' => $valor];
    }

    /** @return list<string> El PLU tal cual y sin ceros a la izquierda: así se registra de una u otra forma. */
    public static function variantes(string $plu): array
    {
        return array_values(array_unique(array_filter([$plu, ltrim($plu, '0')], fn (string $variante): bool => $variante !== '')));
    }

    private static function controlValido(string $codigo): bool
    {
        $suma = 0;

        for ($i = 0; $i < 12; $i++) {
            $suma += (int) $codigo[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $suma % 10) % 10 === (int) $codigo[12];
    }
}
