<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Config\EnvironmentLoader;
use RuntimeException;

/** Operator-pinned single OIDC issuer; no URLs are accepted from browser input. */
final readonly class SkiF4erConfig
{
    public string $issuer;
    public string $clientId;
    public string $redirectUri;
    public string $clientSecret;
    public string $caFile;
    public string $postLogoutRedirectUri;

    public function __construct()
    {
        if (EnvironmentLoader::getString('SKIF4ER_ID_ENABLED', 'false') !== 'true') {
            throw new RuntimeException('SkiF4er ID is disabled.');
        }
        $this->issuer = rtrim(EnvironmentLoader::getString('SKIF4ER_ID_ISSUER'), '/');
        $this->clientId = EnvironmentLoader::getString('SKIF4ER_ID_CLIENT_ID');
        $this->redirectUri = EnvironmentLoader::getString('SKIF4ER_ID_REDIRECT_URI');
        $this->caFile = EnvironmentLoader::getString('SKIF4ER_ID_CA_FILE');
        $this->postLogoutRedirectUri = EnvironmentLoader::getString('SKIF4ER_ID_POST_LOGOUT_REDIRECT_URI');
        if ($this->postLogoutRedirectUri!=='') {
            self::assertHttps($this->postLogoutRedirectUri);
            if (!self::sameOrigin($this->postLogoutRedirectUri,$this->redirectUri)) {
                throw new RuntimeException('Logout return URL must use the application origin.');
            }
        }
        if ($this->clientId === '' || strlen($this->clientId) > 256 || preg_match('/[^\x21-\x7e]/', $this->clientId)) {
            throw new RuntimeException('Invalid SkiF4er ID client ID.');
        }
        self::assertHttps($this->issuer);
        self::assertHttps($this->redirectUri);
        $secretFile = EnvironmentLoader::getString('SKIF4ER_ID_CLIENT_SECRET_FILE');
        if ($secretFile === '' || !str_starts_with($secretFile, '/') || is_link($secretFile) || !is_file($secretFile)
            || (fileperms($secretFile) & 0077) !== 0 || (filesize($secretFile) ?: 0) > 8192) {
            throw new RuntimeException('SkiF4er ID secret must be a private absolute regular file (0600).');
        }
        $secret = file_get_contents($secretFile);
        if (!is_string($secret) || strlen(trim($secret)) < 16 || strpbrk(trim($secret), "\r\n\0") !== false) {
            throw new RuntimeException('Invalid SkiF4er ID client secret.');
        }
        $this->clientSecret = trim($secret);
        if ($this->caFile !== '' && (!str_starts_with($this->caFile, '/') || !is_file($this->caFile) || is_link($this->caFile))) {
            throw new RuntimeException('Invalid SkiF4er ID CA bundle.');
        }
    }

    /** Strict HTTPS URL, no credentials, fragments or encoded authority surprises. */
    public static function assertHttps(string $url): void
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_contains($url, '#')) {
            throw new RuntimeException('Invalid OIDC HTTPS URL.');
        }
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? null) !== 'https' || empty($p['host']) || isset($p['user'], $p['pass'])
            || isset($p['user']) || isset($p['pass']) || isset($p['query']) || !preg_match('/^[a-zA-Z0-9.-]+$/D', $p['host'])) {
            throw new RuntimeException('Invalid OIDC HTTPS URL.');
        }
        if (filter_var($p['host'], FILTER_VALIDATE_IP)) throw new RuntimeException('OIDC host must be a DNS name.');
        if (isset($p['port']) && ((int) $p['port'] < 1 || (int)$p['port'] > 65535)) throw new RuntimeException('Invalid OIDC port.');
        if (preg_match('~(?:^|/)(?:\.|\.\.|%2e(?:%2e)?)(?:/|$)~i', $p['path'] ?? '') || str_contains($p['path'] ?? '', '//')) {
            throw new RuntimeException('Unsafe OIDC URL path.');
        }
    }

    public static function sameOrigin(string $a, string $b): bool
    {
        $x = parse_url($a); $y = parse_url($b);
        return is_array($x) && is_array($y)
            && strtolower((string)($x['host'] ?? '')) === strtolower((string)($y['host'] ?? ''))
            && ($x['port'] ?? 443) === ($y['port'] ?? 443) && ($x['scheme'] ?? null) === ($y['scheme'] ?? null);
    }
}
