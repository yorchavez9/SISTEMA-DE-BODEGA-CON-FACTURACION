<?php

namespace App\Modules\Ventas\Enums;

/** Documento que pidió el cliente (catálogo 01 de SUNAT, salvo `Nota`). */
enum DocumentoVenta: string
{
    case Nota = '00';
    case Boleta = '03';
    case Factura = '01';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Nota => 'Nota de venta (interna)',
            self::Boleta => 'Boleta',
            self::Factura => 'Factura',
        };
    }
}
