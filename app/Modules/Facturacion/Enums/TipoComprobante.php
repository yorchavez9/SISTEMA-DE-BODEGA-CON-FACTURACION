<?php

namespace App\Modules\Facturacion\Enums;

/** Códigos del catálogo 01 de SUNAT. */
enum TipoComprobante: string
{
    case Factura = '01';
    case Boleta = '03';
    case NotaCredito = '07';
    /** Guía de remisión remitente: no es un comprobante de pago, pero usa series. */
    case GuiaRemision = '09';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Factura => 'Factura',
            self::Boleta => 'Boleta',
            self::NotaCredito => 'Nota de crédito',
            self::GuiaRemision => 'Guía de remisión',
        };
    }

    /** La serie de una nota empieza con la letra del comprobante que modifica. */
    public function patronSerie(): string
    {
        return match ($this) {
            self::Factura => '/^F[A-Z0-9]{3}$/D',
            self::Boleta => '/^B[A-Z0-9]{3}$/D',
            self::NotaCredito => '/^[FB][A-Z0-9]{3}$/D',
            self::GuiaRemision => '/^T[A-Z0-9]{3}$/D',
        };
    }

    /** Los comprobantes de pago: lo que se emite al vender o devolver. */
    public function esDePago(): bool
    {
        return $this !== self::GuiaRemision;
    }
}
