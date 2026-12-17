<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Config\EnvironmentLoader;
use RuntimeException;

/** Resolve and pin a public endpoint before opening TLS. Never fetch IdP-supplied private IPs. */
final class OidcNetworkPolicy
{
    public static function permitted(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        // Explicitly exclude special-purpose ranges which are not excluded on every PHP release.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $raw = ip2long($ip);
            if ($raw === false) return false;
            foreach ([[0x64400000,10],[0xc6120000,15],[0xc0000000,24],[0xc0000200,24],
                [0xc6336400,24],[0xcb007100,24],[0xe0000000,4]] as [$base,$bits]) {
                $mask = (0xffffffff << (32 - $bits)) & 0xffffffff;
                if (($raw & $mask) === ($base & $mask)) return false;
            }
        }
        return true;
    }

    /** Local TLS testing requires an explicit switch, local environment and a CA file. */
    public static function testLoopback(string $host, string $ip, string $caFile): bool
    {
        return $host === 'localhost'
            && in_array($ip, ['127.0.0.1', '::1'], true)
            && EnvironmentLoader::getString('APP_ENV') === 'local'
            && EnvironmentLoader::getString('SKIF4ER_ID_TEST_LOOPBACK', 'false') === 'true'
            && $caFile !== '' && is_file($caFile) && !is_link($caFile);
    }

    /** @return non-empty-list<string> */
    public static function resolve(string $host, string $caFile = ''): array
    {
        if (!preg_match('/^[a-zA-Z0-9.-]{1,253}$/D', $host)) throw new RuntimeException('Invalid OIDC hostname.');
        $addresses = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) if (is_string($record['ipv6'] ?? null)) $addresses[] = $record['ipv6'];
        }
        $addresses = array_values(array_unique($addresses));
        if ($addresses === [] || count($addresses) > 32) throw new RuntimeException('OIDC DNS resolution failed.');
        foreach ($addresses as $ip) {
            if (!self::permitted($ip) && !self::testLoopback($host, $ip, $caFile)) {
                throw new RuntimeException('OIDC DNS result points to a prohibited address.');
            }
        }
        return $addresses;
    }
}
