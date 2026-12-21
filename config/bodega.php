<?php

return [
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

    // Vencimiento que se propone al fiar.
    'dias_fiado' => 30,

    // Un lote se avisa "por vencer" desde estos días antes de su fecha.
    'dias_por_vencer' => 30,

    'apisperu' => [
        'url' => env('APISPERU_URL', 'https://dniruc.apisperu.com/api/v1'),
    ],
];
