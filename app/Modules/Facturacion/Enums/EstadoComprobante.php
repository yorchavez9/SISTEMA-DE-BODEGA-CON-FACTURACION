<?php

namespace App\Modules\Facturacion\Enums;

/** Solo `Aceptado` significa que SUNAT confirmó el comprobante. */
enum EstadoComprobante: string
{
    case PorEmitir = 'por_emitir';
    case Emitiendo = 'emitiendo';
    /** No se sabe si la API lo recibió: se consulta antes de volver a enviarlo. */
    case Incierto = 'incierto';
    case ErrorDatos = 'error_datos';
    /** Registrado en la API, todavía sin respuesta de SUNAT. */
    case Pendiente = 'pendiente';
    case Enviado = 'enviado';
    case Aceptado = 'aceptado';
    case Rechazado = 'rechazado';
    case Anulando = 'anulando';
    case Anulado = 'anulado';

    /** Un estado que no se reconoce nunca se da por aceptado. */
    public static function deApi(mixed $estado): self
    {
        return match ($estado) {
            'enviado' => self::Enviado,
            'aceptado' => self::Aceptado,
            'rechazado' => self::Rechazado,
            'anulacion_en_proceso' => self::Anulando,
            'anulado' => self::Anulado,
            default => self::Pendiente,
        };
    }

    /**
     * Aún puede llegar a la API con los datos de hoy.
     *
     * @return list<self>
     */
    public static function sinRegistrar(): array
    {
        return [self::PorEmitir, self::Emitiendo, self::Incierto, self::ErrorDatos];
    }

    /**
     * Necesitan que alguien haga algo.
     *
     * @return list<self>
     */
    public static function conProblema(): array
    {
        return [self::ErrorDatos, self::Rechazado];
    }

    /** @return list<self> */
    public static function enProceso(): array
    {
        return [self::PorEmitir, self::Emitiendo, self::Incierto, self::Pendiente, self::Enviado, self::Anulando];
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorEmitir => 'Por enviar',
            self::Emitiendo => 'Enviando',
            self::Incierto => 'Verificando',
            self::ErrorDatos => 'Datos por corregir',
            self::Pendiente => 'Pendiente',
            self::Enviado => 'Enviado a SUNAT',
            self::Aceptado => 'Aceptado',
            self::Rechazado => 'Rechazado',
            self::Anulando => 'Anulando',
            self::Anulado => 'Anulado',
        };
    }
}
