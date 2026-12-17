#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\Auth\Oidc\OidcNetworkPolicy;
use Cajeer\Servers\Auth\Oidc\OidcHttp;
use Cajeer\Servers\Cli\LocalAccessRecoveryCommands;
use Cajeer\Servers\Http\Exception\HttpException;

$count=0;
$check=static function(bool $ok,string $label)use(&$count):void { if (!$ok) throw new RuntimeException('FAIL '.$label);++$count; };
$reject=static function(callable $fn,string $label)use($check):void {
 try {$fn();} catch (Throwable) { $check(true,$label); return; }
 throw new RuntimeException('Expected rejection: '.$label);
};
foreach (['127.0.0.1','10.1.1.1','172.16.0.1','192.168.0.1','169.254.1.1','100.64.10.1',
 '198.18.1.2','192.0.2.5','198.51.100.4','203.0.113.8','224.1.1.1','::1','fe80::1','fc00::1','::ffff:127.0.0.1'] as $ip)
 $check(!OidcNetworkPolicy::permitted($ip),'blocked network destination '.$ip);
foreach (['1.1.1.1','8.8.8.8','2606:4700:4700::1111'] as $ip)
 $check(OidcNetworkPolicy::permitted($ip),'public IP permitted '.$ip);
$reject(fn()=>OidcNetworkPolicy::resolve('localhost'),'localhost prohibited unless explicit local TLS exception');
$reject(fn()=>OidcNetworkPolicy::resolve('bad.local/evil'),'invalid DNS name rejected');
$reject(fn()=>(new OidcHttp('https://example.com'))->request('GET','http://example.com'),'plaintext denied');
$reject(fn()=>(new OidcHttp('https://example.com'))->request('GET','https://other.example.com'),'different-origin endpoint denied');
$reject(fn()=>(new OidcHttp('https://example.com'))->request('GET','https://example.com', ['wrong'=>'form']),'GET body denied');
$reject(fn()=>(new OidcHttp('https://example.com'))->request('POST','https://example.com',[], 'invalid/secret'),'malformed Basic denied');
$uuid='01234567-89ab-cdef-0123-456789abcdef';
$opts=LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id='.$uuid,'--password-file=/tmp/private']);
$check($opts['user-id']===$uuid && !$opts['reset-mfa'],'standard offline recovery options parsed');
$opts=LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id='.$uuid,'--password-file=/tmp/private','--reset-mfa','--acknowledge-mfa-loss']);
$check($opts['reset-mfa'],'explicit MFA-loss acknowledgment parsed');
$reject(fn()=>LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id='.$uuid,'--password-file=/tmp/private','--reset-mfa']),'MFA reset without acknowledgment rejected');
$reject(fn()=>LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id='.$uuid,'--password-file=/tmp/private','--acknowledge-mfa-loss']),'MFA acknowledgment without reset rejected');
$reject(fn()=>LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id=evil','--password-file=/tmp/private']),'invalid admin UUID rejected');
$reject(fn()=>LocalAccessRecoveryCommands::options(['cajeer','auth:recover-local','--user-id='.$uuid,'--password-file=/tmp/private','--password-file=/tmp/private']),'duplicate password file rejected');
$dir=sys_get_temp_dir().'/cajeer-recovery-smoke-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
try {
 $file=$dir.'/private';
 file_put_contents($file,'strong-admin-recovery-passphrase-'.bin2hex(random_bytes(8))."\n");
 chmod($file,0600);
 $check(strlen(LocalAccessRecoveryCommands::passwordFromFile($file))>16,'private recovery password accepted');
 chmod($file,0644);
 $reject(fn()=>LocalAccessRecoveryCommands::passwordFromFile($file),'world-readable password rejected');
 chmod($file,0600);
 symlink($file,$dir.'/link');
 $reject(fn()=>LocalAccessRecoveryCommands::passwordFromFile($dir.'/link'),'password symlink rejected');
 link($file,$dir.'/hardlink');
 $reject(fn()=>LocalAccessRecoveryCommands::passwordFromFile($file),'password hardlink rejected');
 unlink($dir.'/hardlink');
 file_put_contents($file,"short\n");
 $reject(fn()=>LocalAccessRecoveryCommands::passwordFromFile($file),'short password rejected');
} finally { foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir); }
$root=dirname(__DIR__);
$flow=(string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erFlow.php');
$callback=(string)file_get_contents($root.'/core/Auth/Oidc/SkiF4erLoginController.php');
$recovery=(string)file_get_contents($root.'/core/Cli/LocalAccessRecoveryCommands.php');
$check(str_contains($flow,"auth.oidc.begin.") && str_contains($callback,'auth.oidc.callback'),'durable OIDC admission budgets wired');
$check(str_contains($recovery,"r.slug='administrator'") && str_contains($recovery,'password_hash=:hash'),'existing admin + password recovery enforced');
$check(str_contains($recovery,'auth_sessions SET revoked_at=clock_timestamp()') && str_contains($recovery,'auth_external_identities SET enabled=false'),'sessions revoked and external identities disabled');
$check(str_contains($recovery,'GrantRevocation::revoke') && str_contains($recovery,'auth.local.offline_recovery'),'grants revoked and action audited');
echo "SkiF4er Security & Recovery smoke: {$count} PASS. Real PostgreSQL recovery is separate.\n";
