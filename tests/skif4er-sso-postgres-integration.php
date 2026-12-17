#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Disposable real PostgreSQL integration; live provider HTTPS is exercised separately. */
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erSessionRevocation;
use Cajeer\Servers\Auth\SessionCookie;
use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Config\ConfigRepository;
use Cajeer\Servers\Database\ConnectionFactory;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Database\MigrationRunner;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Security\TwoFactorManager;
use Cajeer\Servers\Security\SecretBox;
use Cajeer\Servers\Security\RateLimiter;

if (getenv('CAJEER_PG_TEST')!=='1' || !preg_match('/^cajeer_test_[a-z0-9_]+$/D',(string)getenv('CAJEER_PG_TEST_DATABASE')) || !extension_loaded('pdo_pgsql')) {
    fwrite(STDERR,"Refused: a disposable cajeer_test_* PostgreSQL database and ext-pdo_pgsql required.\n");exit(2);
}
$env=[
 'APP_ENV'=>'local','APP_URL'=>'http://127.0.0.1:8080','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
 'DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
 'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>getenv('CAJEER_PG_TEST_DATABASE'),
 'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer','DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
 'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer',
];
$previous=[];foreach($env as $key=>$value){$previous[$key]=getenv($key);putenv($key.'='.$value);}
$root=sys_get_temp_dir().'/cajeer-sso-'.bin2hex(random_bytes(8));mkdir($root.'/storage/app',0700,true);
$count=0;$created=[];$db=null;
$check=static function(bool $truth,string $label)use(&$count):void {if(!$truth)throw new RuntimeException('FAIL '.$label);$count++;};
$reject=static function(int $status,callable $call,string $label)use($check):void {
 try{$call();}catch(HttpException $error){$check($error->status===$status,$label);return;}
 throw new RuntimeException('Expected HTTP '.$status.': '.$label);
};
try {
 $config=new ConfigRepository(dirname(__DIR__).'/config');
 $db=new DatabaseManager($config,new ConnectionFactory());$pdo=$db->connection();
 $check((int)$pdo->query("SELECT current_setting('server_version_num')")->fetchColumn()>=170000,'PostgreSQL 17+');
 (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
 $check($pdo->query("SELECT to_regclass('auth_oidc_revoked_subjects') IS NOT NULL")->fetchColumn()!==false,'migration 0069 installed');
 $state=new InstallState($root);$state->finish('00000000-0000-4000-8000-000000000001',gmdate('c'));
 $box=new SecretBox();$audit=new AuditLogger($db);$limit=new RateLimiter($box);
 $totp=new TwoFactorManager($db,$box,$audit,$limit);
 $auth=new AuthenticationService($db,$config,$state,new SessionCookie($config),$totp,$limit);
 $logout=new SkiF4erSessionRevocation($db);
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
 if($key===false)throw new RuntimeException('RSA signer unavailable.');
 $rsa=openssl_pkey_get_details($key)['rsa'];
 $jwk=['kty'=>'RSA','kid'=>'sso-db-test','alg'=>'RS256','use'=>'sig',
  'n'=>OidcTokenVerifier::b64($rsa['n']),'e'=>OidcTokenVerifier::b64($rsa['e'])];
 $sign=static function(array $claims)use($key):string {
  $header=OidcTokenVerifier::b64(json_encode(['alg'=>'RS256','kid'=>'sso-db-test'],JSON_THROW_ON_ERROR));
  $body=OidcTokenVerifier::b64(json_encode($claims,JSON_THROW_ON_ERROR));
  if(!openssl_sign($header.'.'.$body,$signature,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('Cannot sign test claim.');
  return $header.'.'.$body.'.'.OidcTokenVerifier::b64($signature);
 };
 $verifier=new OidcTokenVerifier();$issuer='https://id.example.invalid';$client='sso-real-db-test';
 $suffix=bin2hex(random_bytes(8));$subject='sub-'.$suffix;$email='sso-'.$suffix.'@example.invalid';$password='Strong!Password!12345';
 $stmt=$pdo->prepare('INSERT INTO users(email,name,password_hash) VALUES (:email,:name,:hash) RETURNING id::text');
 $stmt->execute(['email'=>$email,'name'=>'SSO Fixture','hash'=>password_hash($password,PASSWORD_ARGON2ID)]);
 $user=(string)$stmt->fetchColumn();$created[]=$user;
 $pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:user,:issuer,:subject)')
   ->execute(['user'=>$user,'issuer'=>$issuer,'subject'=>$subject]);
 $idProof=static function(string $sid)use($issuer,$client,$subject,$sign,$verifier,$jwk):\Cajeer\Servers\Auth\VerifiedExternalIdentity {
  $nonce=OidcTokenVerifier::b64(random_bytes(32));
  $jwt=$sign(['iss'=>$issuer,'aud'=>$client,'sub'=>$subject,'sid'=>$sid,'nonce'=>$nonce,'iat'=>time(),'exp'=>time()+300]);
  return $verifier->verify($jwt,['keys'=>[$jwk]],$issuer,$client,$nonce);
 };
 $cookie=static fn(array $result):HttpRequest=>new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$result['cookie'],2)[0]]);
 $local=$auth->loginOrReject($email,$password,'192.0.2.1');
 $one=$auth->loginVerifiedExternal($idProof('browser-one'),'192.0.2.2');
 $two=$auth->loginVerifiedExternal($idProof('browser-two'),'192.0.2.3');
 $check($auth->authenticate($cookie($one))['auth_method']==='external','first signed SSO login persisted');
 $check($auth->authenticate($cookie($two))['auth_method']==='external','second independent SSO login persisted');
 $rows=$pdo->prepare('SELECT count(*) FROM auth_sessions WHERE provider_sid_hash=:sid');
 $rows->execute(['sid'=>hash('sha256','browser-one')]);
 $check((int)$rows->fetchColumn()===1,'only hash of provider sid stored');
 $event='http://schemas.openid.net/event/backchannel-logout';
 $logoutEvent=static function(?string $sid,?string $sub)use($issuer,$client,$event,$sign,$verifier,$jwk):array {
  $claims=['iss'=>$issuer,'aud'=>$client,'iat'=>time(),'jti'=>bin2hex(random_bytes(16)),
    'events'=>[$event=>(object)[]]];
  if($sub!==null)$claims['sub']=$sub;
  if($sid!==null)$claims['sid']=$sid;
  return $verifier->verifyLogoutToken($sign($claims),['keys'=>[$jwk]],$issuer,$client);
 };
 $e=$logoutEvent('browser-one',$subject);$logout->revokeVerified($e);
 $reject(401,fn()=>$auth->authenticate($cookie($one)),'backchannel revokes matching provider sid');
 $check($auth->authenticate($cookie($two))['auth_method']==='external','unrelated provider sid preserved');
 $check($auth->authenticate($cookie($local))['auth_method']==='password','local session preserved');
 $logout->revokeVerified($e);
 $check($auth->authenticate($cookie($two))['auth_method']==='external','replay cannot revoke another session');
 $reject(401,fn()=>$auth->loginVerifiedExternal($idProof('browser-one'),'192.0.2.4'),'delayed old provider sid blocked');
 $other=$auth->loginVerifiedExternal($idProof('browser-three'),'192.0.2.4');
 $check($auth->authenticate($cookie($other))['auth_method']==='external','independent sid still usable');
 $e2=$logoutEvent(null,$subject);$logout->revokeVerified($e2);
 $reject(401,fn()=>$auth->authenticate($cookie($two)),'subject-only event revokes second session');
 $reject(401,fn()=>$auth->authenticate($cookie($other)),'subject-only event revokes third session');
 $check($auth->authenticate($cookie($local))['auth_method']==='password','password session unaffected by subject logout');
 $reject(401,fn()=>$auth->loginVerifiedExternal($idProof('browser-four'),'192.0.2.5'),'stale ID token blocked by subject watermark');
 $extra=$auth->loginOrReject($email,$password,'192.0.2.6');
 $principal=$auth->authenticate($cookie($local));
 $check($auth->revokeOtherSessions($principal,null)>=1,'revoke other sessions atomically');
 $reject(401,fn()=>$auth->authenticate($cookie($extra)),'other password session revoked');
 $check($auth->authenticate($cookie($local))['auth_method']==='password','current session remains live');
 // Actual local MFA enforces fresh code on mass revocation (including external session lists).
 $secret=TwoFactorManager::base32(random_bytes(20));
 $sealed=$box->seal($secret,'mfa:'.$user);
 $pdo->prepare("INSERT INTO user_mfa(user_id,secret_ciphertext,enabled_at) VALUES (:id,decode(:cipher,'hex'),clock_timestamp())")
   ->execute(['id'=>$user,'cipher'=>bin2hex($sealed)]);
 $pdo->prepare('UPDATE users SET two_factor_enabled=true WHERE id=:id')->execute(['id'=>$user]);
 $otp=TwoFactorManager::totp(TwoFactorManager::decode32($secret),time());
 $mfaLocal=$auth->loginOrReject($email,$password,'192.0.2.7',$otp);
 $principal=$auth->authenticate($cookie($mfaLocal));
 $reject(403,fn()=>$auth->revokeOtherSessions($principal,'000000'),'fresh MFA required');
 $recovery='ABCDEFGH-IJKLMNOP';
 $pdo->prepare('INSERT INTO user_mfa_recovery(user_id,code_hash) VALUES (:id,:hash)')
   ->execute(['id'=>$user,'hash'=>$box->digest(str_replace('-','',$recovery),'mfa-recovery:'.$user)]);
 $check($auth->revokeOtherSessions($principal,$recovery)>=1,'valid one-use recovery code accepted for mass session revocation');
 $reject(403,fn()=>$auth->revokeOtherSessions($principal,$recovery),'reused recovery code refused');
 echo "SkiF4er SSO real PostgreSQL integration: {$count} PASS.\n";
} finally {
 if($db!==null){try{foreach($created as $id){$db->connection()->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);}}catch(Throwable $e){fwrite(STDERR,'Cleanup failed: '.$e::class."\n");}}
 foreach($previous as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
 foreach(glob($root.'/storage/app/*')?:[] as $file)@unlink($file);
 @rmdir($root.'/storage/app');@rmdir($root.'/storage');@rmdir($root);
}
