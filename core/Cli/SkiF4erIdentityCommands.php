<?php
declare(strict_types=1);

namespace Cajeer\Servers\Cli;

use Cajeer\Servers\Auth\Oidc\SkiF4erConfig;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Kernel\Application;
use PDO;
use RuntimeException;

/** Operator-only bootstrapping of an *out-of-band verified* SkiF4er ID subject.
 * No HTTP self-registration, silent email matching, or privileged auto-provisioning.
 */
final class SkiF4erIdentityCommands
{
    public function __construct(private readonly Application $app) {}

    /** @param list<string> $argv */
    public function link(array $argv): int
    {
        $options=[];
        foreach (array_slice($argv,2) as $argument) {
            if (!preg_match('/^--(user-id|subject-file)=(.+)$/D',$argument,$match) || isset($options[$match[1]])) {
                throw new \InvalidArgumentException('Usage: skif4er:link --user-id=UUID --subject-file=/private/subject.txt');
            }
            $options[$match[1]]=$match[2];
        }
        if (count($options)!==2 || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',$options['user-id'])!==1) {
            throw new \InvalidArgumentException('User UUID and private subject file are required.');
        }
        $path=$options['subject-file'];
        if (!str_starts_with($path,'/') || is_link($path) || !is_file($path)
            || (fileperms($path)&0077)!==0 || (filesize($path)?:0)>512) {
            throw new RuntimeException('Identity subject file must be a private absolute regular file (0600).');
        }
        $subject=rtrim((string)file_get_contents($path),"\r\n");
        if ($subject==='' || strlen($subject)>255 || preg_match('/[\x00-\x1f\x7f]/',$subject)) {
            throw new RuntimeException('Invalid SkiF4er ID subject.');
        }
        $issuer=(new SkiF4erConfig())->issuer;
        $state=new InstallState($this->app->basePath());
        if (!$state->isInstalled()) throw new RuntimeException('Installation is incomplete.');
        $db=$this->app->container()->get(DatabaseManager::class);
        if ($db->driver()!=='pgsql') throw new RuntimeException('PostgreSQL is mandatory.');
        $id=$db->transaction(function (PDO $pdo) use ($issuer,$subject,$options): string {
            $user=$pdo->prepare('SELECT id::text FROM users WHERE id=:id AND is_active FOR UPDATE');
            $user->execute(['id'=>$options['user-id']]);
            if (!$user->fetchColumn()) throw new RuntimeException('Active local user not found.');
            $link=$pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:user,:issuer,:subject) ON CONFLICT DO NOTHING RETURNING id::text');
            $link->execute(['user'=>$options['user-id'],'issuer'=>$issuer,'subject'=>$subject]);
            $linked=$link->fetchColumn();
            if (!is_string($linked) || $linked==='') throw new RuntimeException('Identity is already linked.');
            $audit=$pdo->prepare("INSERT INTO audit_log(actor_type,action,target_type,target_id,result,payload) VALUES ('system','auth.external.linked','user',:user,'success',CAST(:data AS jsonb))");
            $audit->execute(['user'=>$options['user-id'],'data'=>json_encode(['source'=>'operator-cli','issuer'=>$issuer],JSON_THROW_ON_ERROR)]);
            return $linked;
        });
        echo json_encode(['linked'=>true,'id'=>$id,'user_id'=>$options['user-id'],'issuer'=>$issuer],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
        return 0;
    }
}
