<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use JsonSerializable;
use Stringable;

/**
 * Cantidad de producto con tres decimales exactos, para venta a granel.
 */
final readonly class Cantidad implements JsonSerializable, Stringable
{
    public const int DECIMALES = 3;

    private function __construct(private BigDecimal $valor) {}

    public static function de(BigDecimal|int|string $valor): self
    {
        return new self(BigDecimal::of($valor)->toScale(self::DECIMALES));
    }

    public function sumar(self $otra): self
    {
        return new self($this->valor->plus($otra->valor));
    }

    public function restar(self $otra): self
    {
        return new self($this->valor->minus($otra->valor));
    }

    public function esMayorQue(self $otra): bool
    {
        return $this->valor->isGreaterThan($otra->valor);
    }

    public function esNegativa(): bool
    {
        return $this->valor->isNegative();
    }

    /**
     * Importe de esta cantidad a un precio unitario, redondeado a céntimos.
     */
    public function importe(BigDecimal|int|string $precioUnitario): Dinero
    {
        return Dinero::redondear($this->valor->multipliedBy($precioUnitario));
    }

    public function __toString(): string
    {
        return (string) $this->valor;
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}
