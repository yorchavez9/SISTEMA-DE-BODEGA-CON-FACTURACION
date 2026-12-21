<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;
use Stringable;

/**
 * Importe en soles con dos decimales exactos.
 */
final readonly class Dinero implements JsonSerializable, Stringable
{
    public const int DECIMALES = 2;

    private function __construct(private BigDecimal $monto) {}

    /**
     * Rechaza importes con más de dos decimales en vez de redondearlos en silencio.
     */
    public static function de(BigDecimal|int|string $monto): self
    {
        return new self(BigDecimal::of($monto)->toScale(self::DECIMALES));
    }

    public static function redondear(BigDecimal|int|string $monto): self
    {
        return new self(BigDecimal::of($monto)->toScale(self::DECIMALES, RoundingMode::HalfUp));
    }

    public static function cero(): self
    {
        return self::de(0);
    }

    public function sumar(self $otro): self
    {
        return new self($this->monto->plus($otro->monto));
    }

    public function restar(self $otro): self
    {
        return new self($this->monto->minus($otro->monto));
    }

    public function esIgualA(self $otro): bool
    {
        return $this->monto->isEqualTo($otro->monto);
    }

    public function esMayorQue(self $otro): bool
    {
        return $this->monto->isGreaterThan($otro->monto);
    }

    public function esNegativo(): bool
    {
        return $this->monto->isNegative();
    }

    public function esCero(): bool
    {
        return $this->monto->isZero();
    }

    public function decimal(): BigDecimal
    {
        return $this->monto;
    }

    public function __toString(): string
    {
        return (string) $this->monto;
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}
