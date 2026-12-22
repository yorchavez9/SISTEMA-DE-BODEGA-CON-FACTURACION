<?php

return [
    /*
     * Varias empresas (varios RUC) en un mismo sistema. Apagado, el sistema es
     * de una sola empresa con todas las sucursales que quiera: Configuración
     * lleva directo a esa empresa y no se crea una segunda.
     */
    'multiempresa' => (bool) env('MULTIEMPRESA', false),

    /*
     * Tasas de IGV que se pueden elegir en Configuración. Con Nuevo RUS la tasa
     * es siempre 0 y no se elige. Se agregan aquí si cambia la ley.
     */
    'igv_tasas' => ['18.00', '10.50'],

    // Impuesto por cada bolsa plástica, en soles.
    'icbper' => '0.50',

    // Desde este total, SUNAT exige identificar al cliente en la boleta.
    'boleta_sin_documento' => '700.00',

    // Sin monedas menores, el efectivo se redondea hacia abajo a este múltiplo.
    'moneda_minima' => '0.10',

    'apisperu' => [
        'url' => env('APISPERU_URL', 'https://dniruc.apisperu.com/api/v1'),
    ],
];
