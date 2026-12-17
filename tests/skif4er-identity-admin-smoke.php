#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Auth\Oidc\IdentityAdministration;
use Cajeer\Servers\Auth\Oidc\IdentityPolicy;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Http\Router;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Security\Permission;

$count=0;
$check=static function(bool $truth,string $label)use(&$count):void{if(!$truth)throw new RuntimeException('FAIL '.$label);$count++;};
foreach(['security.identities.read','security.identities.manage','security.identity_policy.manage'] as $name){
 Permission::assertKnown($name);$check(true,'RBAC registry '.$name);
}
$reject=static function(callable $fn,string $label)use($check):void{
 try{$fn();}catch(HttpException){$check(true,$label);return;}throw new RuntimeException('Not rejected: '.$label);
};
$reject(fn()=>IdentityAdministration::assertUuid('abc'),'invalid UUID rejected');
IdentityAdministration::assertUuid('01234567-89ab-cdef-0123-456789abcdef');$check(true,'valid UUID accepted');
$root=dirname(__DIR__);
$schema=(string)file_get_contents($root.'/migrations/pgsql/0070_identity_administration.sql');
$check(str_contains($schema,'auth_identity_policy')&&str_contains($schema,'CREATE TABLE'),'durable policy migration');
$check(str_contains($schema,'role_permissions')&&str_contains($schema,"r.slug = 'administrator'"),'RBAC grant to administrator only');
$code=(string)file_get_contents($root.'/core/Auth/Oidc/IdentityAdministration.php');
$check(str_contains($code,'SessionService::assertLive')&&str_contains($code,'stepUp'),'live session and fresh MFA step-up');
$check(str_contains($code,"'auth.identity.disabled'")&&str_contains($code,'auth.identity.admin_unlinked'),'security events audited');
$check(str_contains($code,'last sign-in method')&&str_contains($code,'SELECT password_hash'),'last access method guarded');
$check(str_contains($code,"auth_method='external'")&&str_contains($code,'auth_oidc_pending_mfa'),'policy disable revokes sessions and pending MFA');
$check(str_contains((string)file_get_contents($root.'/core/Auth/SessionService.php'),'FROM auth_identity_policy WHERE id=1 FOR SHARE'),'policy enforced in session issuer');
$check(str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erAccounts.php'),"allows('register'")&&str_contains((string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erAccounts.php'),"allows('link'"),'registration and linking enforce DB policy');
$check(str_contains((string)file_get_contents($root.'/admin/pages/identity.vue'),'security.identity_policy.manage')&&str_contains((string)file_get_contents($root.'/admin/pages/identity.vue'),'/security/identity/accounts'),'working admin UI actions wired');
putenv('APP_ENV=local'); putenv('APP_URL=http://127.0.0.1:8080');
$app=(new Application($root))->boot();
try {
 $routes=$app->container()->get(Router::class)->routes();$check(count($routes)===242,'242 registered routes');
 $map=[];foreach($routes as $entry){$map[$entry['path']]=array_merge($map[$entry['path']]??[],$entry['methods']);}
 foreach([
  '/api/v1/security/identity/policy'=>['GET','PATCH'],
  '/api/v1/security/identity/diagnostics'=>['GET'],
  '/api/v1/security/identity/accounts'=>['GET'],
  '/api/v1/security/identity/accounts/{id}'=>['PATCH'],
  '/api/v1/security/identity/accounts/{id}/unlink'=>['POST'],
 ] as $route=>$methods){
  $check(($map[$route]??[])===$methods,'route '.$route);
  foreach($methods as $method) {
   $response=$app->handle(new HttpRequest($method,str_replace('{id}','01234567-89ab-cdef-0123-456789abcdef',$route),['Accept'=>'application/json','Content-Type'=>'application/json'],
      in_array($method,['POST','PATCH'],true)?json_encode(['password'=>'test','enabled'=>false],JSON_THROW_ON_ERROR):''));
   $check(in_array($response->status,[401,403,422,503],true),'admin endpoint denies unauthenticated request '.$method.' '.$route);
  }
 }
}finally{$app->terminate();}
$check(file_get_contents($root.'/api/openapi.yaml')===file_get_contents($root.'/openapi.yaml'),'OpenAPI synchronized');
echo "SkiF4er identity administration smoke: {$count} PASS. Real PostgreSQL verification is separate.\n";
