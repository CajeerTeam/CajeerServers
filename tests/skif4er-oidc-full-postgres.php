#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Full TLS authorization-code/PKCE/JWT -> PostgreSQL session acceptance; real localhost IdP. */
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\Oidc\OidcTokenVerifier;
use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;
use Cajeer\Servers\Auth\Oidc\SkiF4erProvider;
use Cajeer\Servers\Auth\Oidc\SkiF4erFlow;
use Cajeer\Servers\Auth\Oidc\SkiF4erLoginService;
use Cajeer\Servers\Auth\SessionCookie;
use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Config\ConfigRepository;
use Cajeer\Servers\Database\ConnectionFactory;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Database\MigrationRunner;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Security\TwoFactorManager;
use Cajeer\Servers\Security\RateLimiter;
use Cajeer\Servers\Security\SecretBox;
if (getenv('CAJEER_PG_TEST')!=='1' || !preg_match('/^cajeer_test_[a-z0-9_]+$/D',(string)getenv('CAJEER_PG_TEST_DATABASE')) || !extension_loaded('pdo_pgsql')) {
    fwrite(STDERR,"Refused: isolated PostgreSQL 17+ with pdo_pgsql required.\n");exit(2);
}
$dir=getenv('OIDC_FIXTURE_DIR');$port=getenv('OIDC_FIXTURE_PORT');
if (!is_string($dir) || !is_dir($dir) || !is_string($port) || !ctype_digit($port)) throw new RuntimeException('Live TLS IdP fixture unavailable.');
$issuer='https://localhost:'.$port;
$vars=['APP_ENV'=>'local','SKIF4ER_ID_TEST_LOOPBACK'=>'true','SKIF4ER_ID_ENABLED'=>'true',
    'SKIF4ER_ID_ISSUER'=>$issuer,'SKIF4ER_ID_CLIENT_ID'=>'cajeer-acceptance',
    'SKIF4ER_ID_REDIRECT_URI'=>$issuer.'/callback','SKIF4ER_ID_CA_FILE'=>$dir.'/tls.crt',
    'SKIF4ER_ID_CLIENT_SECRET_FILE'=>$dir.'/client_secret',
    'APP_URL'=>'http://127.0.0.1:8080','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
    'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>(string)getenv('CAJEER_PG_TEST_DATABASE'),
    'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer',
    'DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
    'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer'];
$old=[];foreach($vars as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
$secret='accept-secret-'.bin2hex(random_bytes(16));file_put_contents($dir.'/client_secret',$secret);chmod($dir.'/client_secret',0600);
$tmp=sys_get_temp_dir().'/cajeer-full-oidc-pg-'.bin2hex(random_bytes(8));mkdir($tmp.'/storage/app',0700,true);
$count=0;$user=null;$pdo=null;
$check=static function(bool $success,string $label)use(&$count):void{if(!$success)throw new RuntimeException('FAIL '.$label);$count++;};
$denied=static function(callable $run,string $label)use($check):void{try{$run();}catch(Throwable){$check(true,$label);return;}throw new RuntimeException('Accepted invalid '.$label);};
try {
    $config=new ConfigRepository(dirname(__DIR__).'/config');
    $db=new DatabaseManager($config,new ConnectionFactory());$pdo=$db->connection();
    $check((int)$pdo->query("SELECT current_setting('server_version_num')")->fetchColumn()>=170000,'PostgreSQL 17+');
    (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
    $state=new InstallState($tmp);$state->finish('00000000-0000-4000-8000-000000000001',gmdate('c'));
    $box=new SecretBox();$limiter=new RateLimiter($box);$audit=new AuditLogger($db);
    $auth=new AuthenticationService($db,$config,$state,new SessionCookie($config),new TwoFactorManager($db,$box,$audit,$limiter),$limiter);
    $provider=new SkiF4erProvider(new SkiF4erConfig());
    $flow=new SkiF4erFlow($db,$auth,$box,$provider,$limiter);$login=new SkiF4erLoginService($db,$auth,$box);
    $subject='acceptance-'.bin2hex(random_bytes(10));$mail=$subject.'@example.invalid';
    $insert=$pdo->prepare('INSERT INTO users(email,name,password_hash) VALUES (:email,:name,:hash) RETURNING id::text');
    $insert->execute(['email'=>$mail,'name'=>'Acceptance user','hash'=>password_hash(bin2hex(random_bytes(24)),PASSWORD_ARGON2ID)]);
    $user=(string)$insert->fetchColumn();
    $pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:user,:issuer,:subject)')
        ->execute(['user'=>$user,'issuer'=>$issuer,'subject'=>$subject]);
    $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    $rsa=openssl_pkey_get_details($key)['rsa'];
    file_put_contents($dir.'/jwks.json',json_encode(['keys'=>[['kty'=>'RSA','kid'=>'full-integration','alg'=>'RS256','use'=>'sig',
        'n'=>OidcTokenVerifier::b64($rsa['n']),'e'=>OidcTokenVerifier::b64($rsa['e'])]]],JSON_THROW_ON_ERROR));
    $sign=static function(string $nonce)use($key,$issuer,$subject):string {
        $now=time();$claims=['iss'=>$issuer,'aud'=>'cajeer-acceptance','sub'=>$subject,'nonce'=>$nonce,
            'sid'=>'real-https-pg-session','iat'=>$now,'exp'=>$now+300,
            'at_hash'=>OidcTokenVerifier::b64(substr(hash('sha256','fixture-access',true),0,16))];
        $h=OidcTokenVerifier::b64(json_encode(['alg'=>'RS256','kid'=>'full-integration'],JSON_THROW_ON_ERROR));
        $p=OidcTokenVerifier::b64(json_encode($claims,JSON_THROW_ON_ERROR));
        if(!openssl_sign($h.'.'.$p,$sig,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('JWT signing failed.');
        return $h.'.'.$p.'.'.OidcTokenVerifier::b64($sig);
    };
    $prepare=static function(bool $badNonce=false)use($flow,$dir,$sign):array {
        $started=$flow->begin('192.0.2.9');
        parse_str((string)parse_url($started['authorization_url'],PHP_URL_QUERY),$query);
        if (($query['code_challenge_method']??null)!=='S256' || !is_string($query['nonce']??null))throw new RuntimeException('OIDC authorization parameters invalid.');
        file_put_contents($dir.'/challenge',$query['code_challenge']);
        file_put_contents($dir.'/token.json',json_encode(['id_token'=>$sign($badNonce?OidcTokenVerifier::b64(random_bytes(32)):$query['nonce']),
            'access_token'=>'fixture-access','token_type'=>'Bearer'],JSON_THROW_ON_ERROR));
        $browser=SkiF4erFlow::cookieFromHeader($started['state_cookie']);
        if ($browser===null)throw new RuntimeException('Missing OIDC browser binding cookie.');
        return [$query['state'],$browser];
    };
    [$id,$cookie]=$prepare();
    $denied(fn()=>$flow->complete($id,'acceptance-code',OidcTokenVerifier::b64(random_bytes(32))),'cross-browser callback');
    $proof=$flow->complete($id,'acceptance-code',$cookie);
    $check($proof->issuer===$issuer && $proof->subject===$subject,'real HTTPS code exchange produced signed identity');
    $signedIn=$login->accept($proof,'192.0.2.9');
    $check($signedIn['kind']==='signed_in','real signed proof admitted through common login core');
    $session=$auth->authenticate(new HttpRequest('GET','/api/v1/auth/me',['Cookie'=>explode(';',$signedIn['login']['cookie'],2)[0]]));
    $check($session['auth_method']==='external' && $session['user']['id']===$user,'session persisted in real PostgreSQL');
    $denied(fn()=>$flow->complete($id,'acceptance-code',$cookie),'replayed authorization state');
    [$invalidId,$invalidCookie]=$prepare(true);
    $denied(fn()=>$flow->complete($invalidId,'acceptance-code',$invalidCookie),'signed token with incorrect nonce');
    $denied(fn()=>$flow->complete($invalidId,'acceptance-code',$invalidCookie),'bad nonce state consumed');
    [$invalidPkce,$pkceCookie]=$prepare();file_put_contents($dir.'/challenge','malicious-challenge');
    $denied(fn()=>$flow->complete($invalidPkce,'acceptance-code',$pkceCookie),'invalid PKCE token exchange');
    $denied(fn()=>$flow->complete($invalidPkce,'acceptance-code',$pkceCookie),'failed exchange state consumed');
    $sessionCount=$pdo->prepare("SELECT count(*) FROM auth_sessions WHERE user_id=:id AND auth_method='external' AND revoked_at IS NULL");
    $sessionCount->execute(['id'=>$user]);$check((int)$sessionCount->fetchColumn()===1,'invalid callbacks issued no sessions');
    echo "SkiF4er full HTTPS -> PostgreSQL acceptance: {$count} PASS.\n";
} finally {
    if ($pdo!==null && $user!==null)try{$pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$user]);}catch(Throwable $e){fwrite(STDERR,'Cleanup failure: '.$e::class."\n");}
    foreach($old as $k=>$v){if($v===false)putenv($k);else putenv($k.'='.$v);}
    foreach(glob($tmp.'/storage/app/*')?:[] as $f)@unlink($f);
    @rmdir($tmp.'/storage/app');@rmdir($tmp.'/storage');@rmdir($tmp);
}
