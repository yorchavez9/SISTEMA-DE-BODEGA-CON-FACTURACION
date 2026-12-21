<?php

namespace App\Modules\Reportes\Services;

use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use stdClass;

/** Aritmética exacta sobre lo que devuelve la base de datos. */
final class Cifras
{
    public static function dinero(mixed $valor): string
    {
        return (string) Dinero::redondear(self::decimal($valor));
    }

    public static function cantidad(mixed $valor): string
    {
        return (string) self::decimal($valor)->toScale(3, RoundingMode::HalfUp);
    }

    public static function restar(mixed $de, mixed $quitar): string
    {
        return (string) Dinero::redondear(self::decimal($de))->restar(Dinero::redondear(self::decimal($quitar)));
    }

    /**
     * Nulo si no hay entre qué dividir.
     *
     * @param  int<0, max>  $decimales
     */
    public static function dividir(mixed $valor, mixed $entre, int $por = 1, int $decimales = 2): ?string
    {
        $divisor = self::decimal($entre);

        return $divisor->isZero() ? null : (string) self::decimal($valor)->multipliedBy($por)->dividedBy($divisor, $decimales, RoundingMode::HalfUp);
    }

    /** @param  Collection<int, stdClass>  $filas */
    public static function sumar(Collection $filas, string $clave): string
    {
        return (string) $filas->reduce(fn (BigDecimal $suma, stdClass $fila): BigDecimal => $suma->plus(self::decimal($fila->{$clave})), BigDecimal::zero());
    }

    private static function decimal(mixed $valor): BigDecimal
    {
        return BigDecimal::of(is_string($valor) || is_int($valor) ? $valor : 0);
    }
}
