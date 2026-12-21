<?php

namespace App\Modules\Caja\Enums;

enum TipoMovimientoCaja: string
{
    case Venta = 'venta';
    case Abono = 'abono';
    case AbonoAnulado = 'abono_anulado';
    case Reembolso = 'reembolso';
    case Ingreso = 'ingreso';
    case Egreso = 'egreso';
    case PagoProveedor = 'pago_proveedor';
    case PagoProveedorAnulado = 'pago_anulado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Venta => 'Venta',
            self::Abono => 'Abono de fiado',
            self::AbonoAnulado => 'Abono anulado',
            self::Reembolso => 'Reembolso',
            self::Ingreso => 'Ingreso',
            self::Egreso => 'Egreso',
            self::PagoProveedor => 'Pago a proveedor',
            self::PagoProveedorAnulado => 'Pago a proveedor anulado',
        };
    }
}
