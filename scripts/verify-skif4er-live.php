#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Validate the actual independently sealed staging deployment and reachable live issuer.
 * No fixture, source checkout, fabricated marker or unsigned metadata can satisfy this gate.
 * Interactive login / local MFA / SSO logout remain mandatory separate browser E2E checks.
 */
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;

$path = $argv[1] ?? '';
$expected = getenv('CAJEER_SKIF4ER_ACCEPT_ISSUER');
$identity = getenv('CAJEER_CANDIDATE_ID');
if (count($argv) !== 2 || !is_string($expected) || $expected === ''
    || !is_string($identity) || !preg_match('/^[a-f0-9]{64}$/D', $identity)
    || !is_string($path) || !str_starts_with($path, '/')) {
    fwrite(STDERR, "Refused: absolute sealed deployment, pinned issuer and trusted candidate ID are required.\n");
    exit(2);
}
$deployment = realpath($path);
if ($deployment === false || !is_file($deployment.'/bin/cajeer')
    || is_link($deployment.'/.release-candidate.json') || !is_file($deployment.'/.release-candidate.json')) {
    fwrite(STDERR, "Refused: a sealed deployment directory is required.\n");
    exit(2);
}

/** A bounded subprocess without shell interpolation. Failure output is never returned
 * because it could contain tokens, private settings or provider responses.
 */
function executeBounded(array $command, string $cwd, int $seconds, int $maxBytes): string
{
    $timeout = is_executable('/usr/bin/timeout') ? '/usr/bin/timeout' : (is_executable('/bin/timeout') ? '/bin/timeout' : null);
    if ($timeout === null) throw new RuntimeException('GNU timeout is required for live acceptance.');
    $command = [$timeout, '--signal=TERM', '--kill-after=5s', $seconds.'s', ...$command];
    $pipes = [];
    $process = @proc_open($command, [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']], $pipes, $cwd);
    if (!is_resource($process)) throw new RuntimeException('Cannot start deployed verification.');
    // Prevent an untrusted process from exhausting memory. Timeout bounds its lifetime.
    $output = stream_get_contents($pipes[1], $maxBytes + 1);
    fclose($pipes[1]);
    $exit = proc_close($process);
    if ($exit !== 0 || !is_string($output) || strlen($output) > $maxBytes) {
        throw new RuntimeException('Deployed verification failed or timed out.');
    }
    return $output;
}

try {
    SkiF4erConfig::assertHttps($expected);
    $uri = parse_url($expected);
    $host = strtolower((string)($uri['host'] ?? ''));
    if ($host === 'localhost' || str_ends_with($host,'.localhost') || str_ends_with($host,'.invalid')
        || str_ends_with($host,'.test') || str_ends_with($host,'.example')) {
        throw new RuntimeException('A reserved test issuer cannot be accepted as live.');
    }
    if (!hash_equals($identity, (string)hash_file('sha256', $deployment.'/.release-candidate.json'))) {
        throw new RuntimeException('The sealed manifest does not match the trusted release candidate.');
    }
    // Verify every shipped file hash and refuse unknown files or unexpected symlinks.
    executeBounded(['python3', dirname(__FILE__).'/candidate-release.py', 'verify-deployment',
        '--root', $deployment, '--expected-id', $identity], dirname(__DIR__), 120, 4096);
    // The deployed CLI reads the installed environment, not this source checkout's .env.
    $output = executeBounded([PHP_BINARY, 'bin/cajeer', 'skif4er:doctor', '--json'], $deployment, 60, 8192);
    $report = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($report) || ($report['issuer'] ?? null) !== $expected
        || ($report['code_flow'] ?? null) !== true || ($report['pkce'] ?? null) !== 'S256'
        || ($report['id_token_algorithm'] ?? null) !== 'RS256'
        || !is_int($report['jwks_keys'] ?? null) || $report['jwks_keys'] < 1) {
        throw new RuntimeException('Deployed issuer, TLS, JWKS or OIDC protocol differs from acceptance configuration.');
    }
    if (getenv('CAJEER_SKIF4ER_REQUIRE_BACKCHANNEL') !== '0'
        && ($report['backchannel_logout_supported'] ?? null) !== true) {
        throw new RuntimeException('Provider must advertise signed back-channel logout.');
    }
    echo "Verified sealed deployment and live SkiF4er ID issuer, TLS, JWKS and PKCE readiness.\n";
} catch (Throwable $error) {
    // Never print .env contents, provider response, authorization code or access token.
    fwrite(STDERR, "SkiF4er live acceptance failed: ".$error::class."\n");
    exit(1);
}
