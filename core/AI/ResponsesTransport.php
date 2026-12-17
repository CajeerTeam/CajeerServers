<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use RuntimeException;

/** HTTPS-only HTTP transport; production construction always uses the fixed OpenAI origin. */
final readonly class ResponsesTransport
{
    public function __construct(
        private string $endpoint = 'https://api.openai.com/v1/responses',
        private ?string $caFile = null,
    ) {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ($parts['path'] ?? '') !== '/v1/responses'
            || !preg_match('/^[a-zA-Z0-9.-]+$/D', $parts['host'])) {
            throw new RuntimeException('Invalid Responses API HTTPS endpoint.');
        }
        if ($caFile !== null && ($caFile === '' || !is_file($caFile) || is_link($caFile))) {
            throw new RuntimeException('Invalid TLS CA certificate file.');
        }
    }

    /** @return array{status:int,body:string,request_id:string,retry_after:int} */
    public function send(string $json, string $key, string $clientRequestId, int $timeout): array
    {
        if (strlen($json) > 100_000 || $timeout < 1 || $timeout > 120 || !preg_match('/^[a-f0-9]{32}$/D', $clientRequestId)) {
            throw new RuntimeException('Invalid OpenAI transport input.');
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'POST', 'protocol_version' => 1.1,
                'content' => $json, 'ignore_errors' => true,
                'follow_location' => 0, 'max_redirects' => 0, 'timeout' => $timeout,
                'header' => "Authorization: Bearer {$key}\r\nContent-Type: application/json\r\nAccept: application/json\r\n"
                    . "X-Client-Request-Id: {$clientRequestId}\r\nConnection: close\r\n",
            ],
            'ssl' => array_filter([
                'verify_peer' => true, 'verify_peer_name' => true,
                'allow_self_signed' => false,
                'cafile' => $this->caFile,
            ], static fn (mixed $v): bool => $v !== null),
        ]);
        // Never expose PHP warnings containing URLs, response bytes, or request details.
        $stream = @fopen($this->endpoint, 'rb', false, $context);
        if (!is_resource($stream)) {
            throw new RuntimeException('OpenAI HTTPS connection failed; request outcome is uncertain.');
        }
        try {
            $metadata = stream_get_meta_data($stream);
            $status = 0;
            $requestId = '';
            $retryAfter = 0;
            foreach (($metadata['wrapper_data'] ?? []) as $line) {
                if (!is_string($line)) continue;
                if (preg_match('~^HTTP/\S+\s+([1-5][0-9]{2})(?:\s|$)~i', $line, $m)) {
                    $status = (int)$m[1];
                    $requestId = ''; $retryAfter = 0;
                } elseif (preg_match('/^x-request-id:\s*([a-zA-Z0-9._-]{1,128})\s*$/iD', $line, $m)) {
                    $requestId = $m[1];
                } elseif (preg_match('/^retry-after:\s*([0-9]{1,4})\s*$/iD', $line, $m)) {
                    $retryAfter = min((int)$m[1], 3);
                }
            }
            if ($status < 200 || $status >= 600) {
                throw new RuntimeException('OpenAI HTTPS response had invalid status.');
            }
            $body = '';
            while (!feof($stream)) {
                $chunk = @fread($stream, 8192);
                if (!is_string($chunk) || ($chunk === '' && !feof($stream))) {
                    throw new RuntimeException('OpenAI HTTPS response read failed; request outcome is uncertain.');
                }
                $body .= $chunk;
                if (strlen($body) > 1_048_576) {
                    throw new RuntimeException('OpenAI HTTPS response exceeds size limit; request outcome is uncertain.');
                }
            }
            if (stream_get_meta_data($stream)['timed_out'] ?? false) {
                throw new RuntimeException('OpenAI HTTPS response timed out; request outcome is uncertain.');
            }
            return ['status' => $status, 'body' => $body, 'request_id' => $requestId, 'retry_after' => $retryAfter];
        } finally {
            fclose($stream);
        }
    }
}
