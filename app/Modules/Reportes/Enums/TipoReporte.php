<?php

namespace App\Modules\Reportes\Enums;

enum TipoReporte: string
{
    case Ventas = 'ventas';
    case Compras = 'compras';
    case Inventario = 'inventario';
    case Caja = 'caja';
    case Comprobantes = 'comprobantes';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ventas => 'Ventas',
            self::Compras => 'Compras',
            self::Inventario => 'Inventario',
            self::Caja => 'Caja',
            self::Comprobantes => 'Comprobantes',
        };
    }

    /**
     * Formas de agrupar; la primera es la inicial.
     *
     * @return non-empty-array<string, string>
     */
    public function agrupaciones(): array
    {
        return match ($this) {
            self::Ventas => ['dia' => 'Por día', 'mes' => 'Por mes', 'producto' => 'Por producto', 'categoria' => 'Por categoría', 'usuario' => 'Por vendedor'],
            self::Compras => ['proveedor' => 'Por proveedor', 'producto' => 'Por producto', 'dia' => 'Por día', 'mes' => 'Por mes'],
            self::Inventario => ['producto' => 'Por producto', 'movimiento' => 'Por tipo de movimiento'],
            self::Caja => ['turno' => 'Por turno', 'metodo' => 'Por método de pago', 'tipo' => 'Por tipo de movimiento'],
            self::Comprobantes => ['estado' => 'Por estado', 'registro' => 'Registro de ventas'],
        };
    }

    /** Todo el reporte de compras son costos. */
    public function exigeCostos(): bool
    {
        return $this === self::Compras;
    }
}
