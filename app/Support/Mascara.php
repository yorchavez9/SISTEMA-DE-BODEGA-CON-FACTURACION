<?php

namespace App\Support;

/** Muestra lo justo de un secreto para reconocerlo. */
class Mascara
{
    public static function de(string $secreto): string
    {
        return '••••••••'.(strlen($secreto) >= 16 ? substr($secreto, -4) : '');
    }
}
