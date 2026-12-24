<?php

namespace App\Modules\Facturacion\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * El servidor llama a esta dirección con credenciales: exige HTTPS y rechaza
 * equipos de la red interna, por IPv4 y por IPv6. En desarrollo se permite una
 * API local.
 */
class UrlDeApi implements ValidationRule
{
    /** Rangos que filter_var no considera privados ni reservados, pero tampoco son internet. */
    private const RANGOS_INTERNOS = [
        ['100.64.0.0', 10],  // CGNAT
        ['198.18.0.0', 15],  // Pruebas de red
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esSegura($value)) {
            $fail('La dirección debe ser pública y empezar con https://.');
        }
    }

    public static function esSegura(string $url): bool
    {
        return app()->isLocal() ? self::formaValida($url, ['http', 'https']) : self::ipPublica($url) !== null;
    }

    /**
     * La IP pública a la que se debe conectar. Se usa esa misma al llamar: si el
     * nombre se volviera a resolver, podría apuntar a otro equipo (DNS rebinding).
     */
    public static function ipPublica(string $url): ?string
    {
        if (! self::formaValida($url, ['https'])) {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolver($host);

        foreach ($ips as $ip) {
            if (! self::esPublica($ip)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }

    /** @param  list<string>  $esquemas */
    private static function formaValida(string $url, array $esquemas): bool
    {
        $partes = parse_url($url);

        return isset($partes['host'])
            && ! isset($partes['user']) && ! isset($partes['query']) && ! isset($partes['fragment'])
            && in_array($partes['scheme'] ?? '', $esquemas, true);
    }

    /** @return list<string> Todas las direcciones del nombre, IPv4 e IPv6. */
    private static function resolver(string $host): array
    {
        $registros = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];

        foreach ($registros as $registro) {
            $ip = $registro['ip'] ?? $registro['ipv6'] ?? null;

            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        // Sin DNS (o sin AAAA), lo que resuelve el sistema.
        return $ips !== [] ? $ips : (gethostbynamel($host) ?: []);
    }

    private static function esPublica(string $ip): bool
    {
        // Una IPv4 escrita como IPv6 (::ffff:127.0.0.1) se revisa como IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $mapeada) === 1) {
            $ip = $mapeada[1];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            foreach (self::RANGOS_INTERNOS as [$red, $bits]) {
                $mascara = -1 << (32 - $bits);

                if ((ip2long($ip) & $mascara) === (ip2long($red) & $mascara)) {
                    return false;
                }
            }
        }

        return true;
    }
}
