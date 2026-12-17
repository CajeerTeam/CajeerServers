#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;
use Cajeer\Servers\Auth\Oidc\SkiF4erProvider;

$dir=getenv('OIDC_FIXTURE_DIR');$port=getenv('OIDC_FIXTURE_PORT');
if (!is_string($dir) || !is_dir($dir) || !ctype_digit($port)) throw new RuntimeException('Start live TLS fixture first.');
$issuer='https://localhost:'.$port;
putenv("APP_ENV=local"); putenv("SKIF4ER_ID_TEST_LOOPBACK=true");
$secret='test-oidc-secret-'.bin2hex(random_bytes(12));
file_put_contents($dir.'/client_secret',$secret);chmod($dir.'/client_secret',0600);
foreach(['SKIF4ER_ID_ENABLED'=>'true','SKIF4ER_ID_ISSUER'=>$issuer,'SKIF4ER_ID_CLIENT_ID'=>'cajeer-test',
    'SKIF4ER_ID_REDIRECT_URI'=>$issuer.'/callback','SKIF4ER_ID_CLIENT_SECRET_FILE'=>$dir.'/client_secret','SKIF4ER_ID_CA_FILE'=>$dir.'/tls.crt'] as $name=>$value)putenv($name.'='.$value);
$private=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
$rsa=openssl_pkey_get_details($private)['rsa'];
$jwk=['kty'=>'RSA','kid'=>'live-test-1','alg'=>'RS256','use'=>'sig','n'=>OidcTokenVerifier::b64($rsa['n']),'e'=>OidcTokenVerifier::b64($rsa['e'])];
file_put_contents($dir.'/jwks.json',json_encode(['keys'=>[$jwk]],JSON_THROW_ON_ERROR));
$nonce=OidcTokenVerifier::b64(random_bytes(32));$verifier=OidcTokenVerifier::b64(random_bytes(32));
$claims=['iss'=>$issuer,'aud'=>'cajeer-test','sub'=>'live-user','nonce'=>$nonce,'iat'=>time(),'exp'=>time()+300,
    'at_hash'=>OidcTokenVerifier::b64(substr(hash('sha256','local-access',true),0,16))];
$head=OidcTokenVerifier::b64(json_encode(['alg'=>'RS256','kid'=>'live-test-1'],JSON_THROW_ON_ERROR));
$payload=OidcTokenVerifier::b64(json_encode($claims,JSON_THROW_ON_ERROR));
openssl_sign($head.'.'.$payload,$signature,$private,OPENSSL_ALGO_SHA256);
$jwt=$head.'.'.$payload.'.'.OidcTokenVerifier::b64($signature);
file_put_contents($dir.'/token.json',json_encode(['access_token'=>'local-access','token_type'=>'Bearer','id_token'=>$jwt],JSON_THROW_ON_ERROR));
$provider=new SkiF4erProvider(new SkiF4erConfig());
$report=$provider->probe();
if ($report['issuer']!==$issuer || $report['jwks_keys']!==1)throw new RuntimeException('TLS discovery/JWKS probe failed.');
$url=$provider->authorizationUrl(OidcTokenVerifier::b64(random_bytes(32)),$nonce,OidcTokenVerifier::b64(hash('sha256',$verifier,true)));
parse_str(parse_url($url,PHP_URL_QUERY),$query);
if (($query['code_challenge_method']??null)!=='S256'||($query['nonce']??null)!==$nonce)throw new RuntimeException('PKCE URL failed.');
$identity=$provider->exchange('working-authorization-code',$verifier,$nonce);
if ($identity->subject!=='live-user'||$identity->issuer!==$issuer)throw new RuntimeException('Live HTTPS token exchange failed.');
file_put_contents($dir.'/jwks.json',json_encode(['keys'=>[]],JSON_THROW_ON_ERROR));
$deny=new SkiF4erProvider(new SkiF4erConfig());
try{$deny->exchange('working-authorization-code',$verifier,$nonce);throw new RuntimeException('Empty JWKS accepted.');}
catch(RuntimeException $e){if($e->getMessage()==='Empty JWKS accepted.')throw $e;}
echo "LIVE TLS OIDC: verified discovery, JWKS, PKCE URL, token exchange, RSA JWT and fail-closed rotation.\n";
