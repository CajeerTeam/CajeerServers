#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Operator acceptance: real deployed OIDC issuer, HTTPS discovery, public-key retrieval.
 * This is a readiness probe, not proof of an interactive login; Playwright covers that.
 */
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;
use Cajeer\Servers\Auth\Oidc\OidcNetworkPolicy;
$path = $argv[1] ?? '';
$expected = getenv('CAJEER_SKIF4ER_ACCEPT_ISSUER');
if (count($argv)!==2 || !is_string($expected) || $expected==='' || !str_starts_with($path,'/')) {
    fwrite(STDERR,"Refused: absolute sealed deployment and CAJEER_SKIF4ER_ACCEPT_ISSUER are required.\n");exit(2);
}
$deployment=realpath($path);
if ($deployment===false || !is_file($deployment.'/bin/cajeer') || !is_file($deployment.'/.release-candidate.json')) {
    fwrite(STDERR,"Refused: acceptance requires a sealed deployment.\n");exit(2);
}
try {
    SkiF4erConfig::assertHttps($expected);
    $uri=parse_url($expected);
    $host=strtolower((string)($uri['host']??''));
    if ($host==='localhost' || str_ends_with($host,'.localhost') || str_ends_with($host,'.invalid')
        || str_ends_with($host,'.test') || str_ends_with($host,'.example')) {
        throw new RuntimeException('Live issuer may not be a fixture or reserved hostname.');
    }
    // Run the deployed CLI, loading its actual .env, not the source-tree configuration.
    $pipes=[];
    $proc=proc_open([PHP_BINARY,'bin/cajeer','skif4er:doctor','--json'],[
        0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$deployment);
    if (!is_resource($proc))throw new RuntimeException('Cannot start deployed OIDC diagnostics.');
    $output=stream_get_contents($pipes[1],8192);fclose($pipes[1]);
    $errors=stream_get_contents($pipes[2],8192);fclose($pipes[2]);
    $code=proc_close($proc);
    if ($code!==0 || !is_string($output) || strlen($output)>8191)throw new RuntimeException('Deployed OIDC diagnostics failed.');
    $report=json_decode($output,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($report) || ($report['issuer']??null)!==$expected || ($report['code_flow']??null)!==true
        || ($report['pkce']??null)!=='S256' || ($report['id_token_algorithm']??null)!=='RS256'
        || !is_int($report['jwks_keys']??null) || $report['jwks_keys']<1) {
        throw new RuntimeException('Deployed OIDC issuer, TLS, JWKS or protocol differs from acceptance configuration.');
    }
    if (getenv('CAJEER_SKIF4ER_REQUIRE_BACKCHANNEL')!=='0'
        && ($report['backchannel_logout_supported']??null)!==true) {
        throw new RuntimeException('Provider must advertise signed back-channel logout for full SSO acceptance.');
    }
    echo "Real external SkiF4er ID issuer, TLS, discovery, JWKS and PKCE readiness passed.\n";
} catch (Throwable $e) {
    // Do not dump private environment or provider output to CI logs.
    fwrite(STDERR,"SkiF4er live acceptance failed: ".$e->getMessage()."\n");exit(1);
}
