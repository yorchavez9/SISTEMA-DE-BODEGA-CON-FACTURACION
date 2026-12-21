<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Cifra con APP_KEY. Si esa clave cambió (por ejemplo, al restaurar una copia en
 * otro servidor) la credencial queda vacía y se vuelve a escribir en
 * Configuración, en vez de impedir que esa pantalla abra.
 *
 * @implements CastsAttributes<string, string>
 */
class Credencial implements CastsAttributes
{
    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (! is_string($value)) {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning('Una credencial guardada no se puede descifrar con la APP_KEY actual.', ['tabla' => $model->getTable(), 'campo' => $key]);

            return '';
        }
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return Crypt::encryptString((string) $value);
    }
}
