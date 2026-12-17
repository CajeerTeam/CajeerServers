#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Isolated real PostgreSQL acceptance: link/replay/unlink/account provisioning. */
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erAccounts;
use Cajeer\Servers\Auth\Oidc\IdentityPolicy;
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
use Cajeer\Servers\Security\SecretBox;
use Cajeer\Servers\Security\TwoFactorManager;

if (getenv('CAJEER_PG_TEST')!=='1' || !preg_match('/^cajeer_test_[a-z0-9_]+$/D',(string)getenv('CAJEER_PG_TEST_DATABASE'))) {
    fwrite(STDERR,"SKIP: CAJEER_PG_TEST=1 and a disposable cajeer_test_* database are mandatory.\n");exit(77);
}
if (!extension_loaded('pdo_pgsql')) { fwrite(STDERR,"SKIP: ext-pdo_pgsql unavailable.\n");exit(77); }
$env=[
 'APP_ENV'=>'local','APP_URL'=>'http://127.0.0.1:8080','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
 'SKIF4ER_ID_ENABLED'=>'true','SKIF4ER_ID_AUTO_REGISTER'=>'true',
 'DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
 'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>getenv('CAJEER_PG_TEST_DATABASE'),
 'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer','DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
 'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer',
];
$original=[];foreach($env as $key=>$v){$original[$key]=getenv($key);putenv($key.'='.$v);}
$root=sys_get_temp_dir().'/cajeer-oidc-accounts-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/app',0700,true);
$count=0;$created=[];$db=null;
$check=static function(bool $truth,string $label)use(&$count):void{if(!$truth)throw new RuntimeException('FAIL '.$label);$count++;};
$reject=static function(int $code,callable $fn,string $label)use($check):void{
 try{$fn();}catch(HttpException $e){$check($e->status===$code,$label);return;}
 throw new RuntimeException('Expected HTTP '.$code.' for '.$label);
};
try {
 $config=new ConfigRepository(dirname(__DIR__).'/config');
 $db=new DatabaseManager($config,new ConnectionFactory());$pdo=$db->connection();
 $check((int)$pdo->query("SELECT current_setting('server_version_num')")->fetchColumn()>=170000,'PostgreSQL 17+');
 (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
 $check($pdo->query("SELECT to_regclass('auth_oidc_link_requests') IS NOT NULL")->fetchColumn()!==false,'migration 0068 installed');
 $state=new InstallState($root);$state->finish('00000000-0000-4000-8000-000000000001',gmdate('c'));
 $box=new SecretBox();$audit=new AuditLogger($db);$limiter=new RateLimiter($box);
 $totp=new TwoFactorManager($db,$box,$audit,$limiter);
 $auth=new AuthenticationService($db,$config,$state,new SessionCookie($config),$totp,$limiter);
 $originalRegistrationEnabled=$pdo->query('SELECT registration_enabled FROM auth_identity_policy WHERE id=1')->fetchColumn();
 $pdo->exec('UPDATE auth_identity_policy SET registration_enabled=true WHERE id=1');
 $accounts=new SkiF4erAccounts($db,$auth,$totp,$limiter,new IdentityPolicy($db));
 $suffix=bin2hex(random_bytes(8));$issuer='https://id.example.invalid/'.$suffix;$subject='fixture-'.$suffix;
 $email='oidc-existing-'.$suffix.'@example.invalid';$pass='Strong!Password!12345';
 $ins=$pdo->prepare('INSERT INTO users(email,name,password_hash) VALUES (:email,:name,:hash) RETURNING id::text');
 $ins->execute(['email'=>$email,'name'=>'Existing Account','hash'=>password_hash($pass,PASSWORD_ARGON2ID)]);
 $user=(string)$ins->fetchColumn();$created[]=$user;
 $issued=$auth->loginOrReject($email,$pass,'192.0.2.1');
 $principal=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$issued['cookie'],2)[0]]));
 $check($principal['user']['id']===$user,'local password login preserved');
 $reject(403,fn()=>$accounts->stepUp($principal,'incorrect',null),'password reauthentication required');
 $check((int)$pdo->query('SELECT count(*) FROM security_rate_limits')->fetchColumn()>0,'bad credential attempt committed to rate limiter');
 $accounts->stepUp($principal,$pass,null);$check(true,'valid local step-up accepted');
 $stateToken=OidcTokenVerifier::b64(random_bytes(32));$browser=OidcTokenVerifier::b64(random_bytes(32));
 $link=$pdo->prepare("INSERT INTO auth_oidc_link_requests(state_digest,browser_digest,user_id,session_id,expires_at) VALUES (:state,:browser,:user,:session,clock_timestamp() + interval '5 minutes')");
 $link->execute(['state'=>hash('sha256',$stateToken),'browser'=>hash('sha256',$browser),'user'=>$user,'session'=>$principal['id']]);
 $proof=new VerifiedExternalIdentity($issuer,$subject,hash('sha256',random_bytes(32)),time(),time()+600);
 $reject(403,fn()=>$accounts->completeLink($stateToken,OidcTokenVerifier::b64(random_bytes(32)),$proof),'browser binding enforces consent');
 $accounts->completeLink($stateToken,$browser,$proof);$check(true,'verified issuer+subject linked to authenticated user');
 $reject(403,fn()=>$accounts->completeLink($stateToken,$browser,$proof),'one-time link request cannot replay');
 $row=$pdo->prepare('SELECT user_id::text FROM auth_external_identities WHERE issuer=:issuer AND subject=:subject');
 $row->execute(['issuer'=>$issuer,'subject'=>$subject]);$check($row->fetchColumn()===$user,'binding resolved by issuer+subject');
 $ids=$accounts->list($principal);$check(count($ids)===1 && $ids[0]['subject']===$subject,'identity list scoped to current local user');
 $external=$auth->loginVerifiedExternal(new VerifiedExternalIdentity($issuer,$subject,hash('sha256',random_bytes(32)),time(),time()+600),'192.0.2.2');
 $externalPrincipal=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$external['cookie'],2)[0]]));
 $check($externalPrincipal['auth_method']==='external','real linked session issued');
 $accounts->unlink($principal,$ids[0]['id'],$pass,null);
 $check($accounts->list($principal)===[],'unlink deletes identity');
 $reject(401,fn()=>$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$external['cookie'],2)[0]])),'unlink revokes existing linked sessions');
 $local=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$issued['cookie'],2)[0]]));
 $check($local['auth_method']==='password','unlink preserves password sessions');
 $existingEmailProof=new VerifiedExternalIdentity($issuer,'collision-'.$suffix,hash('sha256',random_bytes(32)),time(),time()+600,$email);
 $reject(403,fn()=>$accounts->registerIfEligible($existingEmailProof),'existing email cannot be claimed by unknown subject');
 $newEmail='oidc-created-'.$suffix.'@example.invalid';
 $newProof=new VerifiedExternalIdentity($issuer,'registration-'.$suffix,hash('sha256',random_bytes(32)),time(),time()+600,$newEmail,'OIDC Registered');
 $check($accounts->registerIfEligible($newProof),'new user created from verified email');
 $userStmt=$pdo->prepare('SELECT id::text,password_hash,is_active FROM users WHERE email=:email');$userStmt->execute(['email'=>$newEmail]);
 $row=$userStmt->fetch(PDO::FETCH_ASSOC);$check(is_array($row) && $row['password_hash']===null,'OIDC-only account has no fake password');
 $newUser=$row['id'];$created[]=$newUser;
 $role=$pdo->prepare('SELECT count(*) FROM user_roles WHERE user_id=:id');$role->execute(['id'=>$newUser]);
 $check((int)$role->fetchColumn()===0,'new user has zero RBAC roles');
 $check(!$accounts->registerIfEligible($newProof),'replayed registration does not create second account');
 $registered=$auth->loginVerifiedExternal($newProof,'192.0.2.3');
 $check($registered['user']['id']===$newUser,'new external-only user can log in');
 $reject(401,fn()=>$auth->loginOrReject($newEmail,'some-local-password','192.0.2.3'),'external-only user cannot use password login');
 putenv('SKIF4ER_ID_AUTO_REGISTER=false');
 $check(!$accounts->registerIfEligible(new VerifiedExternalIdentity($issuer,'blocked-'.$suffix,hash('sha256',random_bytes(32)),time(),time()+600,'blocked-'.$suffix.'@example.invalid')),'registration is disabled by policy');
 echo "SkiF4er real PostgreSQL link/unlink/registration integration: {$count} PASS.\n";
} finally {
 if($db!==null){try{$pdo=$db->connection();foreach($created as $id)$pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);if(isset($originalRegistrationEnabled))$pdo->prepare('UPDATE auth_identity_policy SET registration_enabled=:enabled WHERE id=1')->execute(['enabled'=>($originalRegistrationEnabled==='t'||$originalRegistrationEnabled===true)?'true':'false']);}catch(Throwable $e){fwrite(STDERR,'Cleanup failed: '.$e::class."\n");}}
 foreach($original as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
 foreach(glob($root.'/storage/app/*')?:[] as $f) @unlink($f);
 @rmdir($root.'/storage/app');@rmdir($root.'/storage');@rmdir($root);
}
