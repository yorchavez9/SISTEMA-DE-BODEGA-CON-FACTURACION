<?php

return [

    /*
     * Carpeta de las copias. En producción debe estar en otro disco o
     * sincronizarse fuera del servidor: si el equipo se pierde, también la copia.
     */
    'ruta' => env('RESPALDO_RUTA', storage_path('app/respaldos')),

    /* Cifra los archivos con AES-256. Sin esta clave no se pueden abrir. */
    'clave' => env('RESPALDO_CLAVE'),

    'dias' => (int) env('RESPALDO_DIAS', 14),

    /* Carpeta de mysqldump y mysql, si no se encuentran solos. */
    'mysql' => env('RESPALDO_MYSQL'),

];
