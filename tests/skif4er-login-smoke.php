#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\Oidc\SkiF4erLoginService;
use Cajeer\Servers\Auth\Oidc\SkiF4erFlow;
use Cajeer\Servers\Database\SqlStatementParser;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Runtime\HttpResponse;
use Cajeer\Servers\Security\SecurityHeaders;

$count=0;
$check=static function(bool $truth,string $name) use (&$count): void {
    if (!$truth) throw new RuntimeException('FAIL '.$name);
    $count++;
};
$reject=static function(callable $fn,string $name) use ($check): void {
    try { $fn(); } catch (Throwable) { $check(true,$name); return; }
    throw new RuntimeException('Expected rejection: '.$name);
};
$ticket=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');
$check(strlen($ticket)===43,'cryptographic ticket length');
$cookie=SkiF4erLoginService::cookie($ticket,120);
$check(str_starts_with($cookie,SkiF4erLoginService::MFA_COOKIE.'='.$ticket.';'),'MFA ticket in secure named cookie');
$check(str_contains($cookie,'HttpOnly; Secure; SameSite=Strict; Max-Age=120'),'transient MFA cookie flags');
$check(SkiF4erLoginService::ticketFromHeader('hello=world; '.SkiF4erLoginService::MFA_COOKIE.'='.$ticket)===$ticket,'extract MFA only from Cookie header');
$check(SkiF4erLoginService::ticketFromHeader(SkiF4erLoginService::MFA_COOKIE.'='.$ticket.'; '.SkiF4erLoginService::MFA_COOKIE.'='.$ticket)===null,'reject duplicate MFA cookie');
$check(SkiF4erLoginService::ticketFromHeader(SkiF4erLoginService::MFA_COOKIE.'=malformed')===null,'reject malformed ticket');
$check(SkiF4erLoginService::ticketFromHeader(str_repeat('x',8193))===null,'reject oversized Cookie header');
$check(str_contains(SkiF4erLoginService::clearCookie(),'Max-Age=0'),'logout expires pending MFA cookie');
$reject(fn()=>SkiF4erLoginService::cookie('bad',100),'invalid MFA ticket rejected');
$reject(fn()=>SkiF4erLoginService::cookie($ticket,300),'MFA ticket TTL capped');
$first=SkiF4erFlow::clearCookie();$second=SkiF4erLoginService::clearCookie();
$response=(new HttpResponse(303,'',['Location'=>'/login?skif4er=mfa']))->withCookie($first)->withCookie($cookie);
$check(count($response->cookies)===2 && $response->cookies[0]===$first && $response->cookies[1]===$cookie,'redirect emits both independent cookies');
$check($response->headers['Location']==='/login?skif4er=mfa','redirect location is local');
$secured=SecurityHeaders::apply($response,true)->withHeader('X-Request-Id','abc');
$check(count($secured->cookies)===2 && $secured->headers['Cache-Control']==='no-store','security middleware preserves all cookies');
$check(count($secured->withHeader('Cache-Control','no-store')->cookies)===2,'withHeader does not discard cookies');
$reject(fn()=>$response->withCookie("a=b;\r\nX-Unsafe: yes"),'reject cookie header injection');
$reject(fn()=>$response->withHeader('Location',"/\r\nBad: yes"),'reject location header injection');
$session=(new HttpResponse(303,'',['Location'=>'/']))->withCookie($first)->withCookie($second)->withCookie('__Host-cajeer_session=fake; Path=/; HttpOnly; Secure; SameSite=Strict');
$check(count($session->cookies)===3,'success clears both OIDC cookies and sets local session');
$sql=file_get_contents(dirname(__DIR__).'/migrations/pgsql/0067_skif4er_browser_login.sql');
$check(count((new SqlStatementParser())->split($sql))===2,'MFA pending migration contains table and expiry index');
$check(str_contains($sql,'ticket_digest') && str_contains($sql,'sealed_identity') && !str_contains($sql,'id_token'),'pending schema stores only digest and AEAD ciphertext');
$app=(new Application(dirname(__DIR__)))->boot();
try {
    $status=$app->handle(new HttpRequest('GET','/api/v1/auth/skif4er/status',['Accept'=>'application/json']));
    $check($status->status===200,'runtime exposes provider status');
    $json=json_decode($status->body,true,512,JSON_THROW_ON_ERROR);
    $check(array_key_exists('enabled',$json) && is_bool($json['enabled']) && !isset($json['client_secret']),'status contains only enabled boolean');
    if (!$json['enabled']) {
        $start=$app->handle(new HttpRequest('GET','/api/v1/auth/skif4er/start',['Accept'=>'text/html']));
        $check($start->status===404,'disabled provider cannot start browser login');
        $callback=$app->handle(new HttpRequest('GET','/api/v1/auth/skif4er/callback',['Accept'=>'text/html']));
        $check($callback->status===404,'disabled provider cannot accept callback');
    }
    $bad=$app->handle(new HttpRequest('POST','/api/v1/auth/skif4er/start'));
    $check($bad->status===405,'start route is GET only');
} finally { $app->terminate(); }
echo "SkiF4er browser login native security smoke: {$count} PASS. Real database and identity-provider acceptance are separate.\n";
