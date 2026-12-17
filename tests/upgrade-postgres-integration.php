#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Real PostgreSQL 17/18, Redis and encrypted pg_dump/pg_restore on disposable databases. */
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\Backup\BackupKey;
use Cajeer\Servers\Installer\InstallService;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Credentials\CredentialsVault;
use Cajeer\Servers\Update\UpgradeService;

if (getenv('CAJEER_PG_TEST')!=='1' || !preg_match('/^cajeer_test_[a-z0-9_]+$/D',getenv('CAJEER_PG_TEST_DATABASE')?:'') || !extension_loaded('pdo_pgsql')) {
    fwrite(STDERR,"Refused: explicit disposable PostgreSQL test configuration and pdo_pgsql required.\n"); exit(2);
}
$source=dirname(__DIR__); $dir=sys_get_temp_dir().'/cajeer-upgrade-pg-'.bin2hex(random_bytes(8)); mkdir($dir,0700);
$old=$dir.'/old'; $new=$dir.'/new';
$fromDb='cajeer_test_upgrade_'.bin2hex(random_bytes(6)); $restoreDb='cajeer_test_recovered_'.bin2hex(random_bytes(6)); $drillDb='cajeer_drill_'.bin2hex(random_bytes(6));
$host=getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1'; $port=getenv('CAJEER_PG_TEST_PORT')?:'5432';
$user=getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer'; $pass=getenv('CAJEER_PG_TEST_PASSWORD')?:''; $ssl=getenv('CAJEER_PG_TEST_SSLMODE')?:'disable';
$dsn=static fn(string $db):string=>"pgsql:host=$host;port=$port;dbname=$db;sslmode=$ssl";
$admin=null; $pdo=null; $restored=null; $app=null; $created=[]; $checks=0; $failed=false;
$assert=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL '.$name);$checks++;echo "PASS $name\n";};
$reject=static function(callable $call,string $name)use($assert):void{try{$call();}catch(Throwable){$assert(true,$name);return;}throw new RuntimeException('Expected rejection: '.$name);};
$delete=static function(string $p)use(&$delete):void{if(is_dir($p)&&!is_link($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')$delete($p.'/'.$n);rmdir($p);}else unlink($p);};
try {
    $admin=new PDO($dsn('postgres'),$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach([$fromDb,$restoreDb,$drillDb] as $db){$admin->exec('CREATE DATABASE "'.$db.'"');$created[]=$db;}
    foreach([$old,$new] as $root){
        foreach(['config','routes','storage/app','storage/cache','storage/logs','storage/tmp','storage/files','migrations/pgsql'] as $d)mkdir($root.'/'.$d,0700,true);
        foreach(['config','routes','migrations/pgsql'] as $d)foreach(glob($source.'/'.$d.'/*') as $f)if(is_file($f) && !($root===$old && basename($f)==='0071_openai_api_usage.sql'))copy($f,$root.'/'.$d.'/'.basename($f));
        copy($source.'/.env.example',$root.'/.env.example');
    }
    // 1.1.0 already contains migration 0070; preserve every historical checksum.
    file_put_contents($old.'/VERSION',"1.1.0\n"); copy($source.'/VERSION',$new.'/VERSION');
    // Rehearse the 1.1.0 schema: all seventy historical SQL files are unchanged.
    $installer=new InstallService($old);
    $input=['APP_ENV'=>'local','APP_URL'=>'http://127.0.0.1:8080','APP_KEY'=>'','DB_CONNECTION'=>'pgsql','DB_HOST'=>$host,'DB_PORT'=>$port,'DB_DATABASE'=>$fromDb,'DB_USERNAME'=>$user,'DB_PASSWORD'=>$pass,'DB_SSLMODE'=>$ssl,'DB_SSLROOTCERT'=>'','admin_email'=>'upgrade@example.invalid','admin_name'=>'Upgrade Test','admin_password'=>'Upgrade test private administrator password'];
    $result=$installer->install($input);
    $assert($result['installed']&&count($result['migrations'])===70,'clean install all seventy migrations');
    $oldId=$installer->state()->record()['installation_id'];
    copy($old.'/.env',$new.'/.env');chmod($new.'/.env',0600);
    copy($old.'/storage/app/installed.json',$new.'/storage/app/installed.json');chmod($new.'/storage/app/installed.json',0600);
    $pdo=new PDO($dsn($fromDb),$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $hash=$pdo->query("SELECT password_hash FROM users WHERE email='upgrade@example.invalid'")->fetchColumn();
    $assert(is_string($hash)&&password_verify($input['admin_password'],$hash),'administrator credentials persisted');
    // Create a genuine 1.1.0-format session before the code-only release.
    $oldSession=\Cajeer\Servers\Auth\TokenCodec::issue('cs1');
    $oldCsrf=bin2hex(random_bytes(32));
    $legacy=$pdo->prepare("INSERT INTO auth_sessions(id,user_id,secret_hash,csrf_hash,expires_at,mfa_verified) SELECT :id,id,:secret,:csrf,now()+interval '12 hours',false FROM users WHERE email='upgrade@example.invalid'");
    $legacy->execute(['id'=>$oldSession['id'],'secret'=>$oldSession['hash'],'csrf'=>hash('sha256',$oldCsrf)]);
    $beforeSession=$pdo->query("SELECT id::text,secret_hash,csrf_hash,created_at::text,expires_at::text FROM auth_sessions WHERE id='".$oldSession['id']."'")->fetch(PDO::FETCH_ASSOC);
    $vault='base64:'.base64_encode(random_bytes(32));
    $realRedisPort=getenv('CAJEER_REDIS_TEST_PORT')?:'6379'; $realRedisHost=getenv('CAJEER_REDIS_TEST_HOST')?:'127.0.0.1';
    foreach(['DB_CONNECTION'=>'pgsql','DB_HOST'=>$host,'DB_PORT'=>$port,'DB_DATABASE'=>$fromDb,'DB_USERNAME'=>$user,'DB_PASSWORD'=>$pass,'DB_SSLMODE'=>$ssl,'DB_SSLROOTCERT'=>'','APP_ENV'=>'local','APP_DEBUG'=>'false','APP_URL'=>'http://127.0.0.1:8080','STORAGE_DISK'=>'local','STORAGE_LOCAL_ROOT'=>$new.'/storage/files','VAULT_MASTER_KEY'=>$vault,'VAULT_MASTER_KEY_FILE'=>'','REDIS_HOST'=>$realRedisHost,'REDIS_PORT'=>'1','REDIS_TLS'=>'false'] as $k=>$v)putenv($k.'='.$v);
    file_put_contents($new.'/storage/files/probe.bin',random_bytes(4096)); $fileHash=hash_file('sha256',$new.'/storage/files/probe.bin');
    $key=$dir.'/backup.key';BackupKey::generate($key); $archive=$dir.'/pre-upgrade.cjdr';
    $app=(new Application($new))->boot(); $app->container()->get(CredentialsVault::class)->initialize();
    $upgrade=new UpgradeService($app);
    $reject(fn()=>$upgrade->run($old,$archive,$key),'upgrade requires maintenance'); $upgrade->enable();
    $marker=$new.'/storage/app/installed.json';$markerBytes=file_get_contents($marker);
    $state=json_decode($markerBytes,true);$state['installation_id']='00000000-0000-0000-0000-000000000001';file_put_contents($marker,json_encode($state));
    $reject(fn()=>$upgrade->run($old,$archive,$key),'wrong installation identity rejected before backup');file_put_contents($marker,$markerBytes);
    $state=json_decode($markerBytes,true);$state['version']='0.9.8';file_put_contents($marker,json_encode($state));
    $reject(fn()=>$upgrade->run($old,$archive,$key),'older installation marker cannot skip an upgrade');file_put_contents($marker,$markerBytes);
    $oldSql=$old.'/migrations/pgsql/0060_network_configuration_backup.sql';$sql=file_get_contents($oldSql);file_put_contents($oldSql,$sql."\n-- altered\n");
    $reject(fn()=>$upgrade->run($old,$archive,$key),'source migration checksum drift rejected');file_put_contents($oldSql,$sql);
    $assert(!file_exists($archive)&&$upgrade->status()['upgrade']===null,'no side effects before verified source');
    // Seed a prior completed journal and a valid delegation; 1.1.1 must preserve it.
    $prior=['phase'=>'complete','from'=>'1.0.9','to'=>'1.1.0','installation_id'=>$oldId,'database'=>$fromDb,'upgrade_id'=>bin2hex(random_bytes(16))];
    file_put_contents($new.'/storage/app/upgrade.json',json_encode($prior));chmod($new.'/storage/app/upgrade.json',0600);
    $grant=$pdo->query("INSERT INTO connector_service_grants(workspace_id,target_id,actor_id,asset_id,credential_id,purpose,target_version,credential_version,operation,expires_at) SELECT gen_random_uuid(),gen_random_uuid(),id,gen_random_uuid(),gen_random_uuid(),'ssh',1,1,'inspect',now()+interval '1 hour' FROM users WHERE email='upgrade@example.invalid' RETURNING id")->fetchColumn();
    $pdo->prepare("INSERT INTO collection_plans(grant_id,name,collector_name,interval_seconds,next_due_at) VALUES(:g,'Legacy plan','ssh.inventory',60,now())")->execute(['g'=>$grant]);
    $reject(fn()=>$upgrade->run($old,$archive,$dir.'/missing.key'),'backup failure stops upgrade');
    $assert($upgrade->status()['upgrade']['phase']==='backup'&&!file_exists($archive),'backup failure leaves resumable journal');
    $reject(fn()=>$upgrade->disable(),'incomplete upgrade cannot reopen');
    // Deliberately unavailable Redis: archive and migrations finish, but readiness fails.
    $reject(fn()=>$upgrade->run($old,$archive,$key),'readiness failure keeps upgrade offline');
    $journal=$upgrade->status()['upgrade'];
    $assert($journal['phase']==='verify'&&is_file($archive),'verified backup and migration phase persisted');
    $assert(is_file($new.'/storage/app/upgrade-'.$prior['upgrade_id'].'.json'),'previous complete journal preserved');
    $q=$pdo->prepare('SELECT g.revoked_at IS NULL AND p.enabled FROM connector_service_grants g JOIN collection_plans p ON p.grant_id=g.id WHERE g.id=:id');$q->execute(['id'=>$grant]);
    $assert(in_array($q->fetchColumn(),[true,'t','1',1],true),'migration preserves valid delegation and enabled plan');
    $assert($journal['backup_sha256']===hash_file('sha256',$archive),'backup hash pinned');
    $assert((new InstallState($new))->record()['version']==='1.1.0','failed verification does not advance marker');
    $app->terminate();$app=null;putenv('REDIS_PORT='.$realRedisPort);
    $app=(new Application($new))->boot();$upgrade=new UpgradeService($app);$result=$upgrade->run($old,$archive,$key);
    $assert($result['upgrade']['phase']==='complete'&&$result['maintenance'],'resume completed without reopening');
    $assert($result['upgrade']['backup_sha256']===$journal['backup_sha256'],'resume reused exact archive');
    $assert((new InstallState($new))->record()['version']==='1.1.1','successful verification advances marker');
    $assert((new InstallState($new))->record()['installation_id']===$oldId,'installation identity preserved');
    $assert($pdo->query("SELECT password_hash FROM users WHERE email='upgrade@example.invalid'")->fetchColumn()===$hash,'existing user unchanged');
    $assert((bool)$pdo->query("SELECT to_regclass('auth_oidc_transactions') IS NOT NULL")->fetchColumn(),'OIDC transaction storage migrated');
    $afterSession=$pdo->query("SELECT id::text,secret_hash,csrf_hash,created_at::text,expires_at::text,auth_method,authenticated_at::text FROM auth_sessions WHERE id='".$oldSession['id']."'")->fetch(PDO::FETCH_ASSOC);
    $assert(array_intersect_key($afterSession,$beforeSession)===$beforeSession && $afterSession['auth_method']==='password' && $afterSession['authenticated_at']===$afterSession['created_at'],'migration preserves old session hashes, expiry and identity');
    $oldBrowser=new \Cajeer\Servers\Runtime\HttpRequest('GET','/api/v1/auth/me',['Cookie'=>'cajeer_session='.$oldSession['credential']]);
    $auth=$app->container()->get(\Cajeer\Servers\Auth\AuthenticationService::class);
    $assert($auth->authenticate($oldBrowser)['id']===$oldSession['id'],'old session cookie works after upgrade');
    $assert($app->container()->get(CredentialsVault::class)->check()['ok'],'Vault verifier survives upgrade');
    $reject(fn()=>$upgrade->restore($key,$fromDb,$fromDb,$dir.'/bad-storage',$dir.'/bad-secrets'),'rollback cannot overwrite original database');
    $recovery=$dir.'/recovery';$storage=$dir.'/restored-storage';$report=$upgrade->restore($key,$restoreDb,$restoreDb,$storage,$recovery);
    $assert($report['restored']&&$report['source_version']==='1.0.9','real pg_restore into isolated replacement');
    $restored=new PDO($dsn($restoreDb),$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $assert($restored->query("SELECT installation_id::text FROM cajeer_installation WHERE singleton_id=1")->fetchColumn()===$oldId,'restored installation identity');
    $assert($restored->query("SELECT password_hash FROM users WHERE email='upgrade@example.invalid'")->fetchColumn()===$hash,'restored account data');
    $assert(hash_file('sha256',$storage.'/probe.bin')===$fileHash,'restored storage bytes');
    $assert(trim(file_get_contents($recovery.'/vault.key'))===$vault,'restored Vault key');
    $assert($upgrade->status()['maintenance'],'restore leaves original system offline');
    $assert(!$upgrade->disable()['maintenance'],'explicit readiness gate reopens original system');
    // Exercise the actual managed backup and drill after the current release is opened.
    $managedDir=$dir.'/managed';mkdir($managedDir,0700);
    $managed=new \Cajeer\Servers\Backup\ManagedBackup($app);
    $backupResult=$managed->run($managedDir,null,$key,2,10);
    $assert($backupResult['created']&&is_file($managedDir.'/'.$backupResult['archive']),'managed full backup published with real pg_dump');
    $backupStatus=(new \Cajeer\Servers\Backup\BackupStatus($new.'/storage/app/backup-status.json'))->read();
    $assert($backupStatus['status']==='success'&&$backupStatus['last_success_at']>0,'managed backup status committed');
    $drill=(new \Cajeer\Servers\Backup\RecoveryDrill($app))->run($managedDir.'/'.$backupResult['archive'],$key,$drillDb,$drillDb,$dir.'/drill-files',$dir.'/drill-secrets');
    $assert($drill['schema_valid']&&$drill['cmdb_valid']&&$drill['app_key_valid']&&$drill['vault_initialized_and_verified'],'real managed backup restore validates CMDB, APP_KEY and Vault');
    $assert(hash_file('sha256',$dir.'/drill-files/probe.bin')===$fileHash,'drill recovered storage bytes');
    $assert($pdo->query("SELECT password_hash FROM users WHERE email='upgrade@example.invalid'")->fetchColumn()===$hash,'source unchanged by drill');
    $assert($drill['external_operations_started']===false,'drill never starts remote actions or workers');
    echo "Upgrade and DR PostgreSQL integration: $checks PASS\n";
} catch(Throwable $error){$failed=true;fwrite(STDERR,'FAIL upgrade PostgreSQL integration: '.$error::class."\n");}
finally{
    $app?->terminate();$app=null;$pdo=null;$restored=null;
    if($admin!==null)foreach(array_reverse($created) as $db)try{$admin->exec('DROP DATABASE "'.$db.'" WITH (FORCE)');}catch(Throwable){$failed=true;}
    $delete($dir);
}
exit($failed?1:0);
