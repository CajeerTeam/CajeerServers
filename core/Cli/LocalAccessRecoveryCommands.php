<?php
declare(strict_types=1);

namespace Cajeer\Servers\Cli;

use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Security\GrantRevocation;
use Cajeer\Servers\Update\Maintenance;
use PDO;
use RuntimeException;

/** Deliberately offline, local-operator recovery. No HTTP recovery endpoint or default password. */
final class LocalAccessRecoveryCommands
{
    public function __construct(private readonly Application $app) {}

    /** @param list<string> $argv */
    public function recover(array $argv): int
    {
        $options=self::options($argv);
        $password=self::passwordFromFile($options['password-file']);
        $hashed=password_hash($password,PASSWORD_ARGON2ID);
        if (!is_string($hashed)) throw new RuntimeException('Cannot hash recovery password.');
        unset($password);
        $maintenance=new Maintenance($this->app->basePath());
        $result=$maintenance->exclusive(function() use ($maintenance,$options,$hashed): array {
            if (!$maintenance->active() || $maintenance->requiresUpgrade()) {
                // A failed / incomplete upgrade is not an environment in which to mutate auth tables.
                throw new RuntimeException('Recovery requires maintenance mode and a fully upgraded installation.');
            }
            $journal=$maintenance->journal();
            if ($journal!==null && $journal['phase']!=='complete')
                throw new RuntimeException('Complete or restore the upgrade before recovery.');
            if (!(new InstallState($this->app->basePath()))->isInstalled())
                throw new RuntimeException('Recovery requires an installed application.');
            $db=$this->app->container()->get(DatabaseManager::class);
            if ($db->driver()!=='pgsql') throw new RuntimeException('PostgreSQL is mandatory for recovery.');
            return $db->transaction(function(PDO $pdo)use($options,$hashed):array {
                $stmt=$pdo->prepare('SELECT id::text,is_active FROM users WHERE id=:id FOR UPDATE');
                $stmt->execute(['id'=>$options['user-id']]);
                if (!is_array($stmt->fetch(PDO::FETCH_ASSOC))) throw new RuntimeException('Administrator not found.');
                $role=$pdo->prepare(<<<'SQL'
SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
WHERE ur.user_id=:user AND r.slug='administrator' LIMIT 1
SQL);
                $role->execute(['user'=>$options['user-id']]);
                if (!$role->fetchColumn()) throw new RuntimeException('Offline recovery is restricted to an existing administrator.');
                $user=$options['user-id'];
                $pdo->prepare('UPDATE users SET password_hash=:hash,is_active=true WHERE id=:user')
                    ->execute(['hash'=>$hashed,'user'=>$user]);
                if ($options['reset-mfa']) {
                    $pdo->prepare('DELETE FROM user_mfa_recovery WHERE user_id=:user')->execute(['user'=>$user]);
                    $pdo->prepare('DELETE FROM user_mfa WHERE user_id=:user')->execute(['user'=>$user]);
                    $pdo->prepare('UPDATE users SET two_factor_enabled=false WHERE id=:user')->execute(['user'=>$user]);
                }
                $pdo->prepare('UPDATE auth_external_identities SET enabled=false WHERE user_id=:user')
                    ->execute(['user'=>$user]);
                $pdo->prepare('UPDATE auth_sessions SET revoked_at=clock_timestamp() WHERE user_id=:user AND revoked_at IS NULL')
                    ->execute(['user'=>$user]);
                $pdo->prepare('UPDATE api_tokens SET revoked_at=clock_timestamp() WHERE user_id=:user AND revoked_at IS NULL')
                    ->execute(['user'=>$user]);
                $pdo->prepare('DELETE FROM auth_oidc_link_requests WHERE user_id=:user')->execute(['user'=>$user]);
                GrantRevocation::revoke($pdo,$user);
                $pdo->prepare(<<<'SQL'
INSERT INTO audit_log(actor_type,action,target_type,target_id,result,payload)
VALUES ('system','auth.local.offline_recovery','user',:user,'success',CAST(:metadata AS jsonb))
SQL)->execute(['user'=>$user,'metadata'=>json_encode(['channel'=>'maintenance-cli',
                    'mfa_reset'=>$options['reset-mfa'],'external_bindings_disabled'=>true,
                    'sessions_and_tokens_revoked'=>true],JSON_THROW_ON_ERROR)]);
                return ['recovered'=>true,'user_id'=>$user,'mfa_reset'=>$options['reset-mfa'],
                    'external_bindings_disabled'=>true,'sessions_revoked'=>true];
            });
        },10);
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
        return 0;
    }

    /** @param list<string> $argv @return array{user-id:string,password-file:string,reset-mfa:bool} */
    public static function options(array $argv): array
    {
        $out=[];
        foreach(array_slice($argv,2) as $arg) {
            if ($arg==='--reset-mfa' || $arg==='--acknowledge-mfa-loss') {
                if(isset($out[$arg])) throw new \InvalidArgumentException('Duplicate recovery option.');
                $out[$arg]=true; continue;
            }
            if (!preg_match('/^--(user-id|password-file)=(.+)$/D',$arg,$match) || isset($out[$match[1]]))
                throw new \InvalidArgumentException('Invalid offline recovery option.');
            $out[$match[1]]=$match[2];
        }
        if (!isset($out['user-id'],$out['password-file']) || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',$out['user-id'])!==1
            || isset($out['--acknowledge-mfa-loss'])!==isset($out['--reset-mfa']))
            throw new \InvalidArgumentException('Usage: auth:recover-local --user-id=UUID --password-file=/secure/new-password [--reset-mfa --acknowledge-mfa-loss]');
        return ['user-id'=>$out['user-id'],'password-file'=>$out['password-file'],'reset-mfa'=>isset($out['--reset-mfa'])];
    }

    public static function passwordFromFile(string $path): string
    {
        if (!str_starts_with($path,'/') || is_link($path) || !is_file($path))
            throw new RuntimeException('Recovery password must be a private absolute regular file.');
        $stat=@stat($path);
        if (!is_array($stat) || ($stat['mode'] & 0077)!==0 || $stat['nlink']!==1 || $stat['size']>1026 || $stat['size']<16)
            throw new RuntimeException('Recovery password file must have mode 0600, one link and 16-1024 characters.');
        $raw=@file_get_contents($path);
        if (!is_string($raw)) throw new RuntimeException('Recovery password file is unreadable.');
        $value=rtrim($raw,"\r\n");
        if (strlen($value)<16 || strlen($value)>1024 || preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new RuntimeException('Invalid recovery password.');
        return $value;
    }
}
