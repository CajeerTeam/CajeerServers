#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Disposable real PostgreSQL policy and identity revocation acceptance. */
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\Oidc\IdentityAdministration;
use Cajeer\Servers\Auth\Oidc\IdentityPolicy;
use Cajeer\Servers\Auth\Oidc\SkiF4erAccounts;
use Cajeer\Servers\Auth\SessionCookie;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Config\ConfigRepository;
use Cajeer\Servers\Database\ConnectionFactory;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Database\MigrationRunner;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Security\RateLimiter;
use Cajeer\Servers\Security\Rbac;
use Cajeer\Servers\Security\SecretBox;
use Cajeer\Servers\Security\TwoFactorManager;
if(getenv('CAJEER_PG_TEST')!=='1'||!preg_match('/^cajeer_test_[a-z0-9_]+$/D',(string)getenv('CAJEER_PG_TEST_DATABASE'))||!extension_loaded('pdo_pgsql')) {
 fwrite(STDERR,"Refused: disposable PostgreSQL cajeer_test_* and ext-pdo_pgsql required.\n");exit(2);
}
$env=['APP_ENV'=>'local','APP_URL'=>'http://127.0.0.1:8080', 'APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
 'SKIF4ER_ID_ENABLED'=>'true','SKIF4ER_ID_AUTO_REGISTER'=>'true','SKIF4ER_ID_ISSUER'=>'https://id.example.invalid',
 'DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
 'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>getenv('CAJEER_PG_TEST_DATABASE'),
 'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer','DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
 'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer'];
$original=[];foreach($env as $k=>$v){$original[$k]=getenv($k);putenv($k.'='.$v);}
$tmp=sys_get_temp_dir().'/cajeer-identity-admin-'.bin2hex(random_bytes(8));mkdir($tmp.'/storage/app',0700,true);
$created=[];$db=null;$count=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new RuntimeException('FAIL '.$label);$count++;};
$reject=static function(int $code,callable $fn,string $label)use($check):void{
 try{$fn();}catch(HttpException $e){$check($e->status===$code,$label);return;}
 throw new RuntimeException('Expected HTTP '.$code.' for '.$label);
};
try {
 $config=new ConfigRepository(dirname(__DIR__).'/config');$db=new DatabaseManager($config,new ConnectionFactory());$pdo=$db->connection();
 (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
 $check($pdo->query("SELECT to_regclass('auth_identity_policy') IS NOT NULL")->fetchColumn()!==false,'migration 0070 installed');
 $state=new InstallState($tmp);$state->finish('00000000-0000-4000-8000-000000000001',gmdate('c'));
 $box=new SecretBox();$audit=new AuditLogger($db);$limiter=new RateLimiter($box);
 $totp=new TwoFactorManager($db,$box,$audit,$limiter);$auth=new AuthenticationService($db,$config,$state,new SessionCookie($config),$totp,$limiter);
 $rbac=new Rbac($db,$audit);$policy=new IdentityPolicy($db);$accounts=new SkiF4erAccounts($db,$auth,$totp,$limiter,$policy);
 $service=new IdentityAdministration($db,$rbac,$audit,$policy,$accounts);
 $check($policy->current()['registration_enabled']===false,'registration disabled by default');
 $suffix=bin2hex(random_bytes(8));$pass='Strong!Password!12345';
 $userStmt=$pdo->prepare('INSERT INTO users(email,name,password_hash) VALUES (:email,:name,:hash) RETURNING id::text');
 $userStmt->execute(['email'=>'identity-admin-'.$suffix.'@example.invalid','name'=>'Fixture Admin','hash'=>password_hash($pass,PASSWORD_ARGON2ID)]);
 $user=(string)$userStmt->fetchColumn();$created[]=$user;
 $role=$pdo->prepare("INSERT INTO user_roles(user_id,role_id) SELECT :user,id FROM roles WHERE slug='administrator'");$role->execute(['user'=>$user]);
 $login=$auth->loginOrReject('identity-admin-'.$suffix.'@example.invalid',$pass,'192.0.2.3');
 $principal=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$login['cookie'],2)[0]]));
 $check($rbac->permissionsFor($principal)!==[],'administrator has assigned privileges');
 $check($service->policy($principal)['registration_enabled']===false,'admin sees disabled registration');
 $reject(403,fn()=>$service->updatePolicy($principal,['registration_enabled'=>true],'wrong',null),'step-up rejects wrong password');
 $changed=$service->updatePolicy($principal,['registration_enabled'=>true],$pass,null);
 $check($changed['registration_enabled']===true&&$policy->allows('register'),'admin change affects registration immediately');
 $proof=new VerifiedExternalIdentity('https://id.example.invalid','sub-'.$suffix,hash('sha256',random_bytes(32)),time(),time()+600,'identity-child-'.$suffix.'@example.invalid');
 $check($accounts->registerIfEligible($proof),'registered real external account under policy');
 $stmt=$pdo->prepare('SELECT e.id::text,e.user_id::text FROM auth_external_identities e WHERE e.subject=:sub');
 $stmt->execute(['sub'=>$proof->subject]);$identity=$stmt->fetch(PDO::FETCH_ASSOC);$created[]=$identity['user_id'];
 $external=$auth->loginVerifiedExternal($proof,'192.0.2.8');
 $bindings=$service->identities($principal,50,0);$check(count(array_filter($bindings,fn($b)=>$b['id']===$identity['id']))===1,'admin lists external binding');
 $reject(409,fn()=>$service->updateIdentity($principal,$identity['id'],false,$pass,null),'cannot disable last passwordless identity');
 // Add a second verified binding as the alternate sign-in method for this user.
 $pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES(:user,:issuer,:sub)')
     ->execute(['user'=>$identity['user_id'],'issuer'=>'https://id.example.invalid','sub'=>'alternate-'.$suffix]);
 $service->updateIdentity($principal,$identity['id'],false,$pass,null);
 $check(!\Cajeer\Servers\Auth\SessionService::dbBool($pdo->query("SELECT enabled FROM auth_external_identities WHERE id='".$identity['id']."'")->fetchColumn()),'binding disabled');
 $reject(401,fn()=>$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$external['cookie'],2)[0]])),'disabled identity revokes live session');
 $service->updateIdentity($principal,$identity['id'],true,$pass,null);
 $service->unlink($principal,$identity['id'],$pass,null);
 $check(!$pdo->query("SELECT 1 FROM auth_external_identities WHERE id='".$identity['id']."'")->fetchColumn(),'admin unlink removes binding');
 $newLogin=$auth->loginOrReject('identity-admin-'.$suffix.'@example.invalid',$pass,'192.0.2.3');
 $service->updatePolicy($principal,['external_login_enabled'=>false],$pass,null);
 $check(!$policy->allows('login'),'external sign-in disabled in active policy');
 $reject(401,fn()=>$auth->loginVerifiedExternal(new VerifiedExternalIdentity('https://id.example.invalid','alternate-'.$suffix,hash('sha256',random_bytes(32)),time(),time()+600),'192.0.2.8'),'external login denied after disable');
 $check($auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$newLogin['cookie'],2)[0]]))['auth_method']==='password','local session preserved when provider disabled');
 $check((int)$pdo->query("SELECT count(*) FROM audit_log WHERE action IN ('auth.identity.policy.updated','auth.identity.disabled','auth.identity.enabled','auth.identity.admin_unlinked')")->fetchColumn()>=4,'security changes audited');
 echo "SkiF4er real PostgreSQL identity administration: {$count} PASS.\n";
}finally{
 if($db!==null){try{foreach($created as $id)$db->connection()->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);$db->connection()->exec("UPDATE auth_identity_policy SET external_login_enabled=true,linking_enabled=true,registration_enabled=false,updated_by=NULL WHERE id=1");}catch(Throwable $e){fwrite(STDERR,'Cleanup failed: '.$e::class."\n");}}
 foreach($original as $k=>$v){if($v===false)putenv($k);else putenv($k.'='.$v);}
 foreach(glob($tmp.'/storage/app/*')?:[] as $f)@unlink($f);@rmdir($tmp.'/storage/app');@rmdir($tmp.'/storage');@rmdir($tmp);
}
