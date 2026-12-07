<?php

namespace App\Domain\Api;

/**
 * Webhook adresinin herkese açık bir sunucuya gittiğini doğrular: yalnızca HTTPS,
 * ve adres özel/yerel ağa çözülmemeli (sunucunun iç ağına istek atılmasını önler).
 * Hem kayıtta hem her gönderimde denetlenir.
 */
final class WebhookUrl
{
    public static function isPublic(string $url): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = trim($parts['host'], '[]');

        if (in_array(strtolower($host), ['localhost', 'localhost.localdomain'], true) || str_ends_with(strtolower($host), '.local') || str_ends_with(strtolower($host), '.internal')) {
            return false;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Gönderim için "host:port:ip" sabitlemesi; adres özel ağa çözülüyorsa null.
     * Doğrulanan IP'ye bağlanılır, böylece doğrulama ile istek arasında DNS değişemez.
     */
    public static function pinned(string $url): ?string
    {
        if (! self::isPublic($url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = trim((string) $parts['host'], '[]');
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (self::resolve($host)[0] ?? null);

        return $ip === null ? null : $host.':'.($parts['port'] ?? 443).':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip);
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (app()->runningUnitTests()) {
            // Testlerde ağ çözümü yapılmaz; ".test" uzantılı adresler herkese açık sayılır.
            return str_ends_with($host, '.test') || str_ends_with($host, '.example.com') ? ['93.184.216.34'] : [];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $r): ?string => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
