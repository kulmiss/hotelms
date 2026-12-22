<?php

namespace App\Support;

/**
 * Server addresses typed in Super Admin (the mail server) must be on the internet, not inside the server's own
 * network (SECURITY_REPORT L5 – SSRF): no 127.0.0.1 / localhost, 10.x, 172.16–31.x, 192.168.x, link-local or
 * reserved addresses, also not when a name resolves to one. MAIL_ALLOW_PRIVATE_HOST=true in .env allows them
 * (a mail server on the same machine).
 */
class SafeHost
{
    public static function allowed(string $host): bool
    {
        if (config('hotelms.mail_allow_private_host')) {
            return true;
        }

        return self::isPublic($host);
    }

    /** @var (callable(string): ?list<string>)|null tests: give the addresses of a name (null = the real look-up) */
    private static $resolver = null;

    /** @param (callable(string): ?list<string>)|null $resolver */
    public static function resolveUsing(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** On the internet (calendar links: always, no setting allows the server's own network). */
    public static function isPublic(string $host): bool
    {
        $host = self::clean($host);
        if (self::blockedName($host)) {
            return false;
        }
        $ips = self::addresses($host);
        if ($ips === []) {
            return true; // not found now (no internet, a new name): checked again each time it is used (pin())
        }

        return self::allPublic($ips);
    }

    /**
     * Just before the server opens a link typed by a hotel (calendar link, SMS address): the HTTP options that send the
     * request to the very addresses checked now, so a name cannot point inside the server's network a moment later
     * (DNS rebinding). Null: not allowed (not http/https, inside the network, or the name is not found now).
     *
     * @return array<string, mixed>|null
     */
    public static function pin(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = self::clean((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || self::blockedName($host)) {
            return null;
        }
        $ips = self::addresses($host);
        if ($ips === [] || ! self::allPublic($ips)) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return []; // an address, nothing to look up
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $list = implode(',', array_map(fn (string $ip) => str_contains($ip, ':') ? "[{$ip}]" : $ip, $ips));

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$list}"]]];
    }

    private static function clean(string $host): string
    {
        return strtolower(trim($host, ' .[]'));
    }

    private static function blockedName(string $host): bool
    {
        return $host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal');
    }

    /** @return list<string> */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if (self::$resolver) {
            return array_values((self::$resolver)($host) ?? []);
        }
        $ips = gethostbynamel($host) ?: [];
        if (checkdnsrr($host, 'AAAA')) {
            foreach (dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                if (! empty($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }

        return $ips;
    }

    /** @param list<string> $ips */
    private static function allPublic(array $ips): bool
    {
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
