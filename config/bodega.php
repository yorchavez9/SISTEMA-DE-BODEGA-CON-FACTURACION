<?php

return [
    /*
     * Tasas de IGV que se pueden elegir en Configuración. Con Nuevo RUS la tasa
     * es siempre 0 y no se elige. Se agregan aquí si cambia la ley.
     */
    'igv_tasas' => ['18.00', '10.50'],

    'apisperu' => [
        'url' => env('APISPERU_URL', 'https://dniruc.apisperu.com/api/v1'),
    ],
];
