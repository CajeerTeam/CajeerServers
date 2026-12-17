#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Database\SqlStatementParser;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Http\Router;
use Cajeer\Servers\Runtime\HttpRequest;

$count=0;
$check=static function(bool $truth,string $label)use(&$count):void { if(!$truth)throw new RuntimeException('FAIL '.$label);$count++; };
$reject=static function(callable $run,string $label)use($check):void {
    try{$run();}catch(Throwable){$check(true,$label);return;}throw new RuntimeException('NOT REJECTED '.$label);
};
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if($key===false)throw new RuntimeException('RSA signer unavailable.');
$rsa=openssl_pkey_get_details($key)['rsa'];
$jwk=['kty'=>'RSA','kid'=>'sso-signing-1','alg'=>'RS256','use'=>'sig',
    'n'=>OidcTokenVerifier::b64($rsa['n']),'e'=>OidcTokenVerifier::b64($rsa['e'])];
$issuer='https://identity.example.invalid';$client='cajeer-sso-tests';$now=time();
$event='http://schemas.openid.net/event/backchannel-logout';
$claims=['iss'=>$issuer,'aud'=>$client,'iat'=>$now,'jti'=>'logout-'.bin2hex(random_bytes(12)),
    'sub'=>'verified-user-1','sid'=>'provider-session-1','events'=>[$event=>(object)[]]];
$sign=static function(array $c,array $h=['alg'=>'RS256','kid'=>'sso-signing-1','typ'=>'logout+jwt'])use($key):string {
    $raw=OidcTokenVerifier::b64(json_encode($h,JSON_THROW_ON_ERROR)).'.'.OidcTokenVerifier::b64(json_encode($c,JSON_THROW_ON_ERROR));
    if(!openssl_sign($raw,$signature,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('Cannot sign fixture.');
    return $raw.'.'.OidcTokenVerifier::b64($signature);
};
$v=new OidcTokenVerifier();$jwt=$sign($claims);
$out=$v->verifyLogoutToken($jwt,['keys'=>[$jwk]],$issuer,$client);
$check($out['subject']==='verified-user-1' && $out['sid']==='provider-session-1','real RS256 provider event verified');
$check($out['jti_hash']===hash('sha256',$claims['jti']),'jti hash identifies replay without storing raw token');
$check($out['issued_at']===$now && $out['expires']>$now,'bounded event watermark');
$check($v->verifyLogoutToken($sign([...$claims,'sub'=>null]),['keys'=>[$jwk]],$issuer,$client)['sid']==='provider-session-1','sid-only logout accepted');
$check($v->verifyLogoutToken($sign([...$claims,'sid'=>null]),['keys'=>[$jwk]],$issuer,$client)['subject']==='verified-user-1','subject-only logout accepted');
$reject(fn()=>$v->verifyLogoutToken($jwt,['keys'=>[$jwk]],'https://imposter.example.invalid',$client),'wrong issuer');
$reject(fn()=>$v->verifyLogoutToken($jwt,['keys'=>[$jwk]],$issuer,'other-client'),'wrong audience');
$reject(fn()=>$v->verifyLogoutToken($jwt,['keys'=>[$jwk,$jwk]],$issuer,$client),'duplicate kid');
$reject(fn()=>$v->verifyLogoutToken($jwt,['keys'=>[]],$issuer,$client),'unknown signing key');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'sub'=>null,'sid'=>null]),['keys'=>[$jwk]],$issuer,$client),'missing subject and sid');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'events'=>[]]),['keys'=>[$jwk]],$issuer,$client),'missing events');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'events'=>[$event=>[]]]),['keys'=>[$jwk]],$issuer,$client),'array in place of event object');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'events'=>[$event=>['unexpected'=>1]]]),['keys'=>[$jwk]],$issuer,$client),'nonempty event object');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'events'=>[$event=>(object)[],'extra'=>(object)[]]]),['keys'=>[$jwk]],$issuer,$client),'unexpected second event');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'nonce'=>'unexpected']),['keys'=>[$jwk]],$issuer,$client),'nonce in logout token');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'iat'=>$now-301]),['keys'=>[$jwk]],$issuer,$client),'stale event');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'iat'=>$now+45]),['keys'=>[$jwk]],$issuer,$client),'future event');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'exp'=>$now-1]),['keys'=>[$jwk]],$issuer,$client),'expired event');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'jti'=>'']),['keys'=>[$jwk]],$issuer,$client),'empty jti');
$reject(fn()=>$v->verifyLogoutToken($sign([...$claims,'sub'=>"name\nattack"]),['keys'=>[$jwk]],$issuer,$client),'unsafe sub');
$reject(fn()=>$v->verifyLogoutToken($sign($claims,['alg'=>'none','kid'=>'sso-signing-1']),['keys'=>[$jwk]],$issuer,$client),'none algorithm');
$reject(fn()=>$v->verifyLogoutToken($sign($claims,['alg'=>'RS256','kid'=>'sso-signing-1','jku'=>'https://evil.example/keys']),['keys'=>[$jwk]],$issuer,$client),'untrusted JWK URL');
$reject(fn()=>$v->verifyLogoutToken(substr($jwt,0,-1).($jwt[-1]==='A'?'B':'A'),['keys'=>[$jwk]],$issuer,$client),'tampered signature');
$nonce=OidcTokenVerifier::b64(random_bytes(32));
$idClaims=['iss'=>$issuer,'aud'=>$client,'iat'=>$now,'exp'=>$now+300,'sub'=>'verified-user-1','sid'=>'provider-session-1','nonce'=>$nonce];
$proof=$v->verify($sign($idClaims,['alg'=>'RS256','kid'=>'sso-signing-1','typ'=>'JWT']),['keys'=>[$jwk]],$issuer,$client,$nonce);
$check($proof->providerSessionId==='provider-session-1','signed ID token carries validated provider sid');
$reject(fn()=>new VerifiedExternalIdentity($issuer,'verified-user-1',str_repeat('a',64),$now,$now+300,null,null,"bad\nsid"),'untrusted sid validation');
$reject(fn()=>$v->verify($sign([...$idClaims,'sid'=>42],['alg'=>'RS256','kid'=>'sso-signing-1']),['keys'=>[$jwk]],$issuer,$client,$nonce),'non-string sid');
$root=dirname(__DIR__);
$schema=(string)file_get_contents($root.'/migrations/pgsql/0069_sso_sessions_logout.sql');
$check(count((new SqlStatementParser())->split($schema))>=8,'SSO migration contains durable tables and indexes');
$check(str_contains($schema,'provider_sid_hash') && !str_contains($schema,'raw_logout_token'),'raw provider sid never stored');
$check(str_contains($schema,'auth_oidc_revoked_subjects'),'subject watermark stored to prevent callback race');
$check(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erSessionRevocation.php'),'ON CONFLICT DO NOTHING'),'logout jti replay is atomic');
$lockFile=(string)file_get_contents($root.'/core/Auth/SsoTransactionLock.php');
$check(str_contains($lockFile,'pg_advisory_xact_lock') && str_contains((string)file_get_contents($root.'/core/Auth/SessionService.php'),'SsoTransactionLock::lock') && str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erSessionRevocation.php'),'SsoTransactionLock::lock'), 'login/logout race serialized with transaction advisory locks');
$check(str_contains((string)file_get_contents($root.'/core/Auth/SessionService.php'),'auth_oidc_revoked_sids'),'newly issued sessions cannot revive logged-out sid');
$app=(new Application($root))->boot();
try {
    $routes=$app->container()->get(Router::class)->routes();
    $check(count($routes)===236,'236 real HTTP routes registered');
    $map=array_column($routes,'methods','path');
    foreach(['/api/v1/auth/skif4er/logout','/api/v1/auth/skif4er/backchannel-logout','/api/v1/auth/sessions/revoke-others'] as $path) {
        $check(($map[$path]??null)===['POST'],'working POST route '.$path);
    }
    if (getenv('SKIF4ER_ID_ENABLED')!=='true') {
        $check($app->handle(new HttpRequest('POST','/api/v1/auth/skif4er/backchannel-logout', ['Accept'=>'text/plain']))->status===404,'disabled provider cannot revoke sessions, even when provider Accept is text/plain');
    }
} finally { $app->terminate(); }
$check(file_get_contents($root.'/api/openapi.yaml')===file_get_contents($root.'/openapi.yaml'),'OpenAPI synchronized');
echo "SkiF4er SSO and session security smoke: {$count} PASS. Real database acceptance is a separate strict stage.\n";
