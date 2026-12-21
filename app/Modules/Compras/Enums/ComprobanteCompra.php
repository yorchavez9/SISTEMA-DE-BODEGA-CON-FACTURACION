<?php

namespace App\Modules\Compras\Enums;

/** Documento que entrega el proveedor (catálogo 01 de SUNAT, salvo `Ninguno`). */
enum ComprobanteCompra: string
{
    case Factura = '01';
    case Boleta = '03';
    case Ticket = '12';
    case Ninguno = '00';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Factura => 'Factura',
            self::Boleta => 'Boleta',
            self::Ticket => 'Ticket',
            self::Ninguno => 'Sin comprobante',
        };
    }
}
