<?php

namespace App\Modules\Facturacion\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * El servidor llama a esta dirección con credenciales: exige HTTPS y rechaza
 * equipos de la red interna. En desarrollo se permite una API local.
 */
class UrlDeApi implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esSegura($value)) {
            $fail('La dirección debe ser pública y empezar con https://.');
        }
    }

    public static function esSegura(string $url): bool
    {
        $partes = parse_url($url);
        $host = $partes['host'] ?? null;

        if ($host === null || isset($partes['user']) || isset($partes['query']) || isset($partes['fragment'])) {
            return false;
        }

        if (app()->isLocal()) {
            return in_array($partes['scheme'] ?? '', ['http', 'https'], true);
        }

        if (($partes['scheme'] ?? '') !== 'https') {
            return false;
        }

        $ips = gethostbynamel($host) ?: [];

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return $ips !== [];
    }
}
