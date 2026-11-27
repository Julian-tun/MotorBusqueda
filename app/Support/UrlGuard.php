<?php

namespace App\Support;

use App\Exceptions\UnsafeUrlException;
use Closure;

/**
 * Protección contra SSRF (hallazgo S5).
 *
 * El servidor descarga URLs que envía el cliente; sin esta guardia se podría pedir
 * `http://169.254.169.254/` (metadatos del proveedor), `http://localhost:…` o equipos de
 * la red interna. Reglas:
 *   - solo http/https, sin credenciales en la URL, puertos 80/443 o ≥1024;
 *   - el host se resuelve y TODAS sus IPs deben ser públicas (ni privadas, ni loopback,
 *     ni link-local, ni reservadas, ni IPv4 mapeada en IPv6 hacia una de ellas);
 *   - devuelve la IP validada para "fijarla" en la conexión (evita DNS rebinding).
 */
final class UrlGuard
{
    /** @var Closure(string): list<string> */
    private Closure $resolver;

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  inyectable para tests
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? self::systemResolver(...);
    }

    /**
     * @return array{url: string, host: string, port: int, ip: string}
     *
     * @throws UnsafeUrlException
     */
    public function inspect(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeUrlException('La URL no es válida.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Solo se permiten URLs http o https.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('La URL no puede incluir credenciales.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443], true) && $port < 1024) {
            throw new UnsafeUrlException('Puerto no permitido.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal')) {
            throw new UnsafeUrlException('El destino de la URL no está permitido.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolver)($host);

        if ($ips === []) {
            throw new UnsafeUrlException("No se pudo resolver el dominio {$host}.");
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new UnsafeUrlException('El destino de la URL no está permitido (red privada o reservada).');
            }
        }

        return ['url' => $url, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        // IPv4 mapeada en IPv6 (::ffff:10.0.0.1) → se valida la IPv4 real.
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m) === 1) {
            $ip = $m[1];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Rangos que filter_var no cubre del todo.
        $blocked = ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', 'fc00::/7', 'fe80::/10', '64:ff9b::/96'];

        foreach ($blocked as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if (strncmp($ipBin, $subnetBin, $bytes) !== 0) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = chr((0xFF << (8 - $remainder)) & 0xFF);

        return (ord($ipBin[$bytes]) & ord($mask)) === (ord($subnetBin[$bytes]) & ord($mask));
    }

    /**
     * @return list<string>
     */
    private static function systemResolver(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];

        foreach ($records as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = (string) $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
