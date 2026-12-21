<?php

namespace App\Modules\Inventario\Enums;

enum TipoMovimiento: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Ajuste = 'ajuste';
    case Venta = 'venta';
    case Devolucion = 'devolucion';
    case Compra = 'compra';
    case CompraAnulada = 'compra_anulada';
    case TransferenciaEnviada = 'transferencia_enviada';
    case TransferenciaRecibida = 'transferencia_recibida';
    case TransferenciaAnulada = 'transferencia_anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste por conteo',
            self::Venta => 'Venta',
            self::Devolucion => 'Devolución de cliente',
            self::Compra => 'Compra',
            self::CompraAnulada => 'Compra anulada',
            self::TransferenciaEnviada => 'Transferencia enviada',
            self::TransferenciaRecibida => 'Transferencia recibida',
            self::TransferenciaAnulada => 'Transferencia anulada',
        };
    }
}
