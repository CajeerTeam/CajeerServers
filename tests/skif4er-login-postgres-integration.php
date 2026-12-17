#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Real PostgreSQL-backed end-to-end session and MFA ticket acceptance.
 * Run only against an isolated disposable cajeer_test_* database:
 * CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_oidc_login php tests/skif4er-login-postgres-integration.php
 */
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\Oidc\SkiF4erLoginService;
use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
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
    fwrite(STDERR,"SKIP: CAJEER_PG_TEST=1 and a disposable cajeer_test_* database are mandatory.\n"); exit(77);
}
if (!extension_loaded('pdo_pgsql')) { fwrite(STDERR,"SKIP: ext-pdo_pgsql is unavailable.\n"); exit(77); }
$env=[
 'APP_ENV'=>'local','APP_URL'=>'http://127.0.0.1:8080', 'APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
 'DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
 'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>getenv('CAJEER_PG_TEST_DATABASE'),
 'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer','DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
 'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer',
];
$original=[];foreach ($env as $key=>$value) { $original[$key]=getenv($key); putenv($key.'='.$value); }
$root=sys_get_temp_dir().'/cajeer-oidc-login-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/app',0700,true);
$count=0;$userIds=[];$db=null;
$check=static function(bool $truth,string $label)use(&$count):void {if(!$truth)throw new RuntimeException('FAIL '.$label);$count++;};
$reject=static function(int $status,callable $fn,string $label)use($check):void {
    try{$fn();}catch(HttpException $e){$check($e->status===$status,$label);return;}
    throw new RuntimeException('Expected HTTP '.$status.': '.$label);
};
try {
    $config=new ConfigRepository(dirname(__DIR__).'/config');
    $db=new DatabaseManager($config,new ConnectionFactory());$pdo=$db->connection();
    $check((int)$pdo->query("SELECT current_setting('server_version_num')")->fetchColumn()>=170000,'PostgreSQL 17+');
    (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
    $check($pdo->query("SELECT to_regclass('auth_oidc_pending_mfa') IS NOT NULL")->fetchColumn()!==false,'migration 0067 applied');
    $state=new InstallState($root);
    $state->finish('00000000-0000-4000-8000-000000000001',gmdate('c'));
    $box=new SecretBox();$audit=new AuditLogger($db);$limiter=new RateLimiter($box);
    $auth=new AuthenticationService($db,$config,$state,new SessionCookie($config),new TwoFactorManager($db,$box,$audit,$limiter),$limiter);
    $login=new SkiF4erLoginService($db,$auth,$box);
    $issuer='https://id.test.invalid/'.bin2hex(random_bytes(8));
    $subject='test-'.bin2hex(random_bytes(8));
    $email='oidc-login-'.bin2hex(random_bytes(8)).'@example.invalid';
    $q=$pdo->prepare('INSERT INTO users (email,name,password_hash) VALUES (:email,:name,:hash) RETURNING id::text');
    $q->execute(['email'=>$email,'name'=>'OIDC Login Test','hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_ARGON2ID)]);
    $userId=(string)$q->fetchColumn();$userIds[]=$userId;
    // Proof is created by a signature-verification adapter; never sourced from the browser.
    $newProof=static fn ():VerifiedExternalIdentity=>new VerifiedExternalIdentity($issuer,$subject,hash('sha256',random_bytes(32)),time(),time()+600);
    $reject(401,static fn()=>$login->accept($newProof(),'192.0.2.6'),'unlinked external identity denied');
    $pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:id,:issuer,:subject)')
        ->execute(['id'=>$userId,'issuer'=>$issuer,'subject'=>$subject]);
    $direct=$login->accept($newProof(),'192.0.2.6');
    $check($direct['kind']==='signed_in' && $direct['login']['user']['id']===$userId,'linked non-MFA user signed in immediately');
    $session=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$direct['login']['cookie'],2)[0]]));
    $check($session['auth_method']==='external' && $session['user']['id']===$userId,'external browser session authenticates');
    $secret=TwoFactorManager::base32(random_bytes(20));
    $sealed=$box->seal($secret,'mfa:'.$userId);
    $pdo->prepare('INSERT INTO user_mfa(user_id,secret_ciphertext,enabled_at) VALUES (:id,decode(:cipher,\'hex\'),clock_timestamp())')
        ->execute(['id'=>$userId,'cipher'=>bin2hex($sealed)]);
    $pdo->prepare('UPDATE users SET two_factor_enabled=true WHERE id=:id')->execute(['id'=>$userId]);
    $check($auth->externalRequiresMfa($newProof())===true,'local MFA policy detected');
    $pending=$login->accept($newProof(),'192.0.2.7');
    $check($pending['kind']==='mfa_required','verified proof held for 2FA step');
    $ticket=SkiF4erLoginService::ticketFromHeader(explode(';',$pending['cookie'],2)[0]);
    $check(is_string($ticket),'pending ticket returned only as protected browser cookie');
    $row=$pdo->prepare('SELECT sealed_identity,attempts FROM auth_oidc_pending_mfa WHERE ticket_digest=:digest');
    $row->execute(['digest'=>hash('sha256',$ticket)]);$saved=$row->fetch(PDO::FETCH_ASSOC);
    $check(is_array($saved) && !str_contains($saved['sealed_identity'],$subject),'pending identity is encrypted at rest');
    $reject(401,static fn()=>$login->finish('bad','000000','192.0.2.7'),'malformed browser ticket denied');
    $reject(401,static fn()=>$login->finish($ticket,'000000','192.0.2.7'),'wrong TOTP rejected');
    $row->execute(['digest'=>hash('sha256',$ticket)]);$check((int)$row->fetch(PDO::FETCH_ASSOC)['attempts']===1,'wrong TOTP increments durable retry counter');
    $code=TwoFactorManager::totp(TwoFactorManager::decode32($secret),time());
    $confirmed=$login->finish($ticket,$code,'192.0.2.7');
    $check($confirmed['user']['id']===$userId,'correct local TOTP completes external login');
    $mfaSession=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$confirmed['cookie'],2)[0]]));
    $check($mfaSession['auth_method']==='external' && $mfaSession['mfa_verified']===true,'issued session records external + MFA');
    $reject(401,static fn()=>$login->finish($ticket,$code,'192.0.2.7'),'MFA ticket cannot be replayed after success');
    $pdo->prepare('UPDATE auth_external_identities SET enabled=false WHERE user_id=:id')->execute(['id'=>$userId]);
    $reject(401,static fn()=>$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$confirmed['cookie'],2)[0]])),'disabled identity revokes completed session');
    echo "SkiF4er real PostgreSQL/browser MFA session integration: {$count} PASS.\n";
} finally {
    if ($db!==null) {
        try { $pdo=$db->connection();foreach ($userIds as $id) $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]); }
        catch(Throwable $e){fwrite(STDERR,'Cleanup failed: '.$e::class."\n");}
    }
    foreach($original as $key=>$value) { if($value===false)putenv($key);else putenv($key.'='.$value); }
    foreach(glob($root.'/storage/app/*')?:[] as $f) @unlink($f);
    @rmdir($root.'/storage/app');@rmdir($root.'/storage');@rmdir($root);
}
