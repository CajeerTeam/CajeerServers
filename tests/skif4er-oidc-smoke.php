#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;
use Cajeer\Servers\Auth\Oidc\SkiF4erFlow;
use Cajeer\Servers\Auth\Oidc\OidcHttp;

$count=0;
$check=static function(bool $ok,string $label)use(&$count):void {if(!$ok)throw new RuntimeException('FAIL: '.$label);$count++;};
$reject=static function(callable $fn,string $label)use($check):void {try{$fn();}catch(RuntimeException){$check(true,$label);return;}throw new RuntimeException('NOT REJECTED: '.$label);};
$private=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if($private===false)throw new RuntimeException('OpenSSL RSA unavailable.');
$pub=openssl_pkey_get_details($private)['rsa'];
$jwk=['kty'=>'RSA','kid'=>'rotation-1','alg'=>'RS256','use'=>'sig','n'=>OidcTokenVerifier::b64($pub['n']),'e'=>OidcTokenVerifier::b64($pub['e'])];
$issuer='https://identity.example.invalid';$client='cajeer-test';$nonce=OidcTokenVerifier::b64(random_bytes(32));
$claims=['iss'=>$issuer,'aud'=>$client,'sub'=>'user-123','nonce'=>$nonce,'iat'=>time(),'exp'=>time()+900,'at_hash'=>OidcTokenVerifier::b64(substr(hash('sha256','bearer-token',true),0,16))];
$jwt=static function(array $body,array $header=['alg'=>'RS256','kid'=>'rotation-1','typ'=>'JWT'])use($private):string {
    $data=OidcTokenVerifier::b64(json_encode($header,JSON_THROW_ON_ERROR)).'.'.OidcTokenVerifier::b64(json_encode($body,JSON_THROW_ON_ERROR));
    if(!openssl_sign($data,$sig,$private,OPENSSL_ALGO_SHA256))throw new RuntimeException('Signing failed.');
    return $data.'.'.OidcTokenVerifier::b64($sig);
};
$v=new OidcTokenVerifier();
$valid=$jwt($claims);
$identity=$v->verify($valid,['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token');
$check($identity->issuer===$issuer && $identity->subject==='user-123','valid signed RS256 token accepted');
$check($identity->assertionDigest===hash('sha256',$valid),'SHA-256 of exact token passed to assertion replay defense');
$reject(fn()=>$v->verify($valid,['keys'=>[$jwk]],$issuer,$client,'wrong','bearer-token'),'wrong nonce');
$reject(fn()=>$v->verify($valid,['keys'=>[$jwk]],'https://imposter.example',$client,$nonce,'bearer-token'),'wrong issuer');
$reject(fn()=>$v->verify($valid,['keys'=>[$jwk]],$issuer,'other-client',$nonce,'bearer-token'),'wrong audience');
$reject(fn()=>$v->verify($valid,['keys'=>[$jwk]],$issuer,$client,$nonce,'wrong-access-token'),'at_hash mismatch');
$reject(fn()=>$v->verify($valid,['keys'=>[$jwk, $jwk]],$issuer,$client,$nonce,'bearer-token'),'duplicate kid rejected');
$reject(fn()=>$v->verify($valid,['keys'=>[]],$issuer,$client,$nonce,'bearer-token'),'unknown kid rejected');
$reject(fn()=>$v->verify(substr($valid,0,-1).($valid[-1]==='A'?'B':'A'),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token'),'altered signature rejected');
$reject(fn()=>$v->verify($jwt($claims,['alg'=>'none','kid'=>'rotation-1']),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token'),'none algorithm rejected');
$reject(fn()=>$v->verify($jwt([...$claims,'exp'=>time()-1]),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token'),'expired token rejected');
$reject(fn()=>$v->verify($jwt([...$claims,'iat'=>time()+120]),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token'),'future issued token rejected');
$reject(fn()=>$v->verify($jwt([...$claims,'aud'=>[$client,'other']]),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token'),'multiple audiences require azp');
$check($v->verify($jwt([...$claims,'aud'=>[$client,'other'],'azp'=>$client]),['keys'=>[$jwk]],$issuer,$client,$nonce,'bearer-token')->subject==='user-123','authorized party accepted');
$reject(fn()=>OidcTokenVerifier::decode('AR=='),'noncanonical base64url refused');
$reject(fn()=>SkiF4erConfig::assertHttps('http://identity.example.invalid'),'HTTP issuer refused');
$reject(fn()=>SkiF4erConfig::assertHttps('https://user:pass@identity.example.invalid'),'userinfo refused');
$reject(fn()=>SkiF4erConfig::assertHttps('https://identity.example.invalid/path/../escape'),'path traversal refused');
$reject(fn()=>SkiF4erConfig::assertHttps('https://127.0.0.1'),'IP literal refused');
$check(SkiF4erConfig::sameOrigin('https://example.test/path','https://example.test/keys'),'same issuer origin');
$check(!SkiF4erConfig::sameOrigin('https://example.test','https://other.example.test'),'origin mismatch');
$check(SkiF4erFlow::cookieFromHeader('a=b; '.SkiF4erFlow::COOKIE.'='.OidcTokenVerifier::b64(random_bytes(32)))!==null,'one browser cookie');
$check(SkiF4erFlow::cookieFromHeader(SkiF4erFlow::COOKIE.'='.OidcTokenVerifier::b64(random_bytes(32)).'; '.SkiF4erFlow::COOKIE.'='.OidcTokenVerifier::b64(random_bytes(32)))===null,'duplicate browser cookie refused');
$check(str_contains(SkiF4erFlow::clearCookie(),'Secure; SameSite=Lax'),'OIDC cookie secure');
$check((new \Cajeer\Servers\Database\SqlStatementParser())->split(file_get_contents(dirname(__DIR__).'/migrations/pgsql/0066_skif4er_oidc.sql'))!==[], 'OIDC PostgreSQL migration parsed');
$check(str_contains(file_get_contents(dirname(__DIR__).'/core/Auth/Oidc/SkiF4erFlow.php'),'DELETE FROM auth_oidc_transactions'),'single-use OIDC transaction consumed');
echo "SkiF4er OIDC native crypto/security smoke: {$count} PASS. Real HTTPS and PostgreSQL are separate.\n";
