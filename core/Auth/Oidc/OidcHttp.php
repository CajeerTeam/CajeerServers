<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use RuntimeException;

/** Actual TLS HTTP client, deliberately without redirects, proxy support or cookies. */
final class OidcHttp
{
    public function __construct(private readonly string $issuer, private readonly string $caFile = '') {}

    public function request(string $method, string $url, array $fields = [], ?string $basic = null): string
    {
        if (!in_array($method, ['GET','POST'], true)) throw new RuntimeException('Invalid OIDC HTTP method.');
        SkiF4erConfig::assertHttps($url);
        if (!SkiF4erConfig::sameOrigin($this->issuer, $url)) throw new RuntimeException('OIDC endpoint changes issuer origin.');
        $headers = ["Accept: application/json", "Connection: close"];
        $body = '';
        if ($method === 'POST') {
            $body = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
            if (strlen($body) > 12000) throw new RuntimeException('OIDC request too large.');
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        } elseif ($fields !== []) throw new RuntimeException('GET cannot have form data.');
        if ($basic !== null) {
            if ($method !== 'POST') throw new RuntimeException('OIDC client secret cannot be used with GET.');
            $headers[] = 'Authorization: Basic ' . $basic;
        }
        $ssl = ['verify_peer'=>true, 'verify_peer_name'=>true, 'SNI_enabled'=>true, 'disable_compression'=>true];
        if ($this->caFile !== '') $ssl['cafile'] = $this->caFile;
        $context = stream_context_create([
            'http' => ['method'=>$method, 'header'=>implode("\r\n", $headers), 'content'=>$body, 'ignore_errors'=>true,
                'follow_location'=>0, 'max_redirects'=>0, 'timeout'=>5, 'protocol_version'=>1.1],
            'ssl' => $ssl,
        ]);
        $stream = @fopen($url, 'rb', false, $context);
        if (!is_resource($stream)) throw new RuntimeException('OIDC TLS request failed.');
        try {
            $rawHeaders = stream_get_meta_data($stream)['wrapper_data'] ?? [];
            $statusLine = $rawHeaders[0] ?? '';
            if (!preg_match('~^HTTP/\d(?:\.\d)?\s+([0-9]{3})\b~', $statusLine, $m)) throw new RuntimeException('Invalid OIDC HTTP response.');
            $status = (int)$m[1];
            if ($status < 200 || $status >= 300) throw new RuntimeException('OIDC provider request rejected (HTTP ' . $status . ').');
            $reply = stream_get_contents($stream, 131073);
            if (!is_string($reply) || strlen($reply) > 131072 || (stream_get_meta_data($stream)['timed_out'] ?? false)) {
                throw new RuntimeException('OIDC response exceeded limit or timed out.');
            }
            return $reply;
        } finally {
            fclose($stream);
        }
    }
}
