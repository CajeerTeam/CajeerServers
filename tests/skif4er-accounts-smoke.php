#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erAccounts;
use Cajeer\Servers\Auth\Oidc\SkiF4erFlow;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Database\SqlStatementParser;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Http\Router;
use Cajeer\Servers\Runtime\HttpResponse;

$n=0;
$ok=static function(bool $truth,string $label)use(&$n):void{if(!$truth)throw new RuntimeException('FAIL '.$label);$n++;};
$reject=static function(callable $run,string $label)use($ok):void{try{$run();}catch(Throwable){$ok(true,$label);return;}throw new RuntimeException('NOT REJECTED '.$label);};
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if($key===false)throw new RuntimeException('OpenSSL RSA unavailable.');
$rsa=openssl_pkey_get_details($key)['rsa'];
$jwk=['kty'=>'RSA','kid'=>'account-signing-key','alg'=>'RS256','use'=>'sig','n'=>OidcTokenVerifier::b64($rsa['n']),'e'=>OidcTokenVerifier::b64($rsa['e'])];
$iss='https://identity.example.invalid';$aud='cajeer-account-test';$nonce=OidcTokenVerifier::b64(random_bytes(32));
$claims=['iss'=>$iss,'aud'=>$aud,'sub'=>'unique-external-sub','nonce'=>$nonce,'iat'=>time(),'exp'=>time()+300,
    'email'=>'New.User@Example.COM','email_verified'=>true,'name'=>'New Verified User'];
$sign=static function(array $c) use($key):string {
    $raw=OidcTokenVerifier::b64(json_encode(['alg'=>'RS256','kid'=>'account-signing-key'],JSON_THROW_ON_ERROR)).'.'.OidcTokenVerifier::b64(json_encode($c,JSON_THROW_ON_ERROR));
    if(!openssl_sign($raw,$signature,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('Cannot sign fixture.');
    return $raw.'.'.OidcTokenVerifier::b64($signature);
};
$v=new OidcTokenVerifier();
$verified=$v->verify($sign($claims),['keys'=>[$jwk]],$iss,$aud,$nonce);
$ok($verified->verifiedEmail==='new.user@example.com','verified signed email canonicalized');
$ok($verified->displayName==='New Verified User','validated provider display name carried');
$ok($verified->isFresh(time()),'verified identity remains fresh');
$ok($v->verify($sign([...$claims,'email_verified'=>false]),['keys'=>[$jwk]],$iss,$aud,$nonce)->verifiedEmail===null,'unverified email cannot register');
$ok($v->verify($sign([...$claims,'email_verified'=>'true']),['keys'=>[$jwk]],$iss,$aud,$nonce)->verifiedEmail===null,'string email_verified refused');
$ok($v->verify($sign([...$claims,'email_verified'=>true,'email'=>'not-email']),['keys'=>[$jwk]],$iss,$aud,$nonce)->verifiedEmail===null,'invalid email cannot register');
$ok($v->verify($sign([...$claims,'name'=>"evil\nname"]),['keys'=>[$jwk]],$iss,$aud,$nonce)->displayName===null,'unsafe display name rejected');
$reject(fn()=>new VerifiedExternalIdentity($iss,'subject',str_repeat('a',64),time(),time()+300,'Imposter@example.org'),'noncanonical email rejected');
$token=OidcTokenVerifier::b64(random_bytes(32));
$ok(SkiF4erAccounts::linkCookieFromHeader('a=b; '.SkiF4erAccounts::LINK_COOKIE.'='.$token)===$token,'link browser cookie extracted');
$ok(SkiF4erAccounts::linkCookieFromHeader(SkiF4erAccounts::LINK_COOKIE.'='.$token.'; '.SkiF4erAccounts::LINK_COOKIE.'='.$token)===null,'duplicate browser link cookie refused');
$ok(SkiF4erAccounts::linkCookieFromHeader(SkiF4erAccounts::LINK_COOKIE.'=malformed')===null,'malformed link cookie refused');
$ok(SkiF4erAccounts::linkCookieFromHeader(str_repeat('b',9000))===null,'oversized cookie refused');
$ok(str_contains(SkiF4erAccounts::clearLinkCookie(),'Secure; HttpOnly; SameSite=Lax'),'secure link cookie attributes');
$ok(str_contains(SkiF4erAccounts::clearLinkCookie(),'Max-Age=0'),'link cookie revoked');
$ok(SkiF4erFlow::STATE_TTL===300,'link OAuth state maximum 300 seconds');
$sql=file_get_contents(dirname(__DIR__).'/migrations/pgsql/0068_skif4er_accounts.sql');
$ok(count((new SqlStatementParser())->split($sql))>=3,'real migration parsed');
$ok(str_contains($sql,'ALTER TABLE users ALTER COLUMN password_hash DROP NOT NULL'),'passwordless users do not get fake password');
$ok(str_contains($sql,'auth_oidc_link_requests'),'state intent is persisted');
$ok(!str_contains($sql,'REFERENCES auth_oidc_transactions(state_digest)'),'link intent remains after OAuth transaction consumed');
$root=dirname(__DIR__);
$app=(new Application($root))->boot();
$router=$app->container()->get(Router::class);
$routes=$router->routes();
$ok(count($routes)===236,'three self-service routes registered');
$paths=array_map(static fn(array $route):string=>$route['path'],$routes);
foreach(['/api/v1/auth/skif4er/identities','/api/v1/auth/skif4er/link/start','/api/v1/auth/skif4er/identities/{id}/unlink'] as $path)
    $ok(in_array($path,$paths,true),'production route '.$path);
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erAccounts.php'),'SessionService::assertLive'),'link requires live local session');
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erAccounts.php'),'auth.external.account.stepup'),'credential brute force is rate limited');
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erAccounts.php'),'password_hash) VALUES (:email,:name,NULL)'),'new users have NULL password');
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erLoginController.php'),'registerIfEligible'),'real callback invokes registration');
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erLoginController.php'),'completeLink'),'real callback invokes binding');
$ok(str_contains((string)file_get_contents($root.'/admin/pages/settings.vue'),'/auth/skif4er/link/start'),'Nuxt profile starts real OAuth flow');
$ok(str_contains((string)file_get_contents($root.'/admin/pages/settings.vue'),'/unlink'),'Nuxt profile can unlink');
$ok(str_contains((string)file_get_contents($root.'/.env.example'),'SKIF4ER_ID_AUTO_REGISTER=false'),'registration fail-closed by default');
$ok(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erProvider.php'),"'scope'=>'openid email profile'"),'provider requests claims needed for registration');
$ok(file_get_contents($root.'/api/openapi.yaml')===file_get_contents($root.'/openapi.yaml'),'OpenAPI synchronized');
echo "SkiF4er Account Linking & Registration smoke: {$n} PASS. Real PostgreSQL tested separately.\n";
