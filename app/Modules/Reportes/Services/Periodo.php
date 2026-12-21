<?php

namespace App\Modules\Reportes\Services;

use Carbon\CarbonImmutable;

/** Días completos, ambos incluidos. */
final readonly class Periodo
{
    public const int DIAS_MAXIMOS = 366;

    private function __construct(
        public CarbonImmutable $desde,
        public CarbonImmutable $hasta,
        public bool $recortado = false,
    ) {}

    public static function entre(CarbonImmutable $desde, CarbonImmutable $hasta): self
    {
        [$desde, $hasta] = $desde->greaterThan($hasta) ? [$hasta, $desde] : [$desde, $hasta];
        $minimo = $hasta->startOfDay()->subDays(self::DIAS_MAXIMOS - 1);
        $recortado = $desde->startOfDay()->lessThan($minimo);

        return new self($recortado ? $minimo : $desde->startOfDay(), $hasta->startOfDay(), $recortado);
    }

    /** Lo que no sea una fecha válida se cambia por el mes en curso. */
    public static function deTexto(mixed $desde, mixed $hasta): self
    {
        return self::entre(
            self::fecha($desde) ?? CarbonImmutable::today()->startOfMonth(),
            self::fecha($hasta) ?? CarbonImmutable::today(),
        );
    }

    public static function hoy(): self
    {
        return self::entre(CarbonImmutable::today(), CarbonImmutable::today());
    }

    /** Primer instante fuera del período. */
    public function fin(): CarbonImmutable
    {
        return $this->hasta->addDay();
    }

    /** @return list<string> */
    public function dias(): array
    {
        $dias = [];

        for ($dia = $this->desde; $dia->lessThanOrEqualTo($this->hasta); $dia = $dia->addDay()) {
            $dias[] = $dia->toDateString();
        }

        return $dias;
    }

    /** @return list<string> */
    public function meses(): array
    {
        return array_values(array_unique(array_map(fn (string $dia): string => substr($dia, 0, 7), $this->dias())));
    }

    private static function fecha(mixed $texto): ?CarbonImmutable
    {
        if (! is_string($texto) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $partes) !== 1) {
            return null;
        }

        return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]) ? CarbonImmutable::parse($texto) : null;
    }
}
