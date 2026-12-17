<?php
declare(strict_types=1);
namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Audit\AuditLogger;
use Cajeer\Servers\Auth\SessionService;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Security\Rbac;
use PDO;

/** Real transactional administration of the live OIDC provider and account bindings. */
final class IdentityAdministration
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly Rbac $rbac,
        private readonly AuditLogger $audit,
        private readonly IdentityPolicy $policy,
        private readonly SkiF4erAccounts $accounts,
    ) {}

    /** @param array<string,mixed> $principal */
    public function policy(array $principal): array
    {
        $this->rbac->requirePermission($principal,'security.identities.read');
        $data=$this->policy->current();
        // Never leak provider credentials or private keys through the admin API.
        $data['environment_enabled']=\Cajeer\Servers\Config\EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false')==='true';
        $data['environment_registration_allowed']=\Cajeer\Servers\Config\EnvironmentLoader::getString('SKIF4ER_ID_AUTO_REGISTER','false')==='true';
        return $data;
    }

    /** @param array<string,mixed> $principal */
    public function identities(array $principal, int $limit = 50, int $offset = 0): array
    {
        $this->rbac->requirePermission($principal,'security.identities.read');
        if ($limit<1 || $limit>100 || $offset<0 || $offset>10000)
            throw new HttpException(422,'Invalid pagination.','validation_failed');
        $stmt=$this->database->connection()->prepare(<<<'SQL'
SELECT e.id::text,e.user_id::text,u.email,u.name,u.is_active,e.issuer,e.subject,e.enabled,e.created_at::text,
  (SELECT count(*)::int FROM auth_sessions s WHERE s.external_identity_id=e.id
   AND s.revoked_at IS NULL AND s.expires_at>clock_timestamp()) AS active_sessions,
  (u.password_hash IS NOT NULL) AS has_local_password
FROM auth_external_identities e JOIN users u ON u.id=e.user_id
ORDER BY e.created_at DESC,e.id DESC LIMIT :limit OFFSET :offset
SQL);
        $stmt->bindValue(':limit',$limit,PDO::PARAM_INT);
        $stmt->bindValue(':offset',$offset,PDO::PARAM_INT);
        $stmt->execute();
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row) {
            foreach(['enabled','is_active','has_local_password'] as $field)
                $row[$field]=SessionService::dbBool($row[$field]);
            $row['active_sessions']=(int)$row['active_sessions'];
        }
        unset($row);
        return $rows;
    }

    /** @param array<string,mixed> $principal @param array<string,bool> $settings */
    public function updatePolicy(array $principal,array $settings,string $password,?string $mfa):array
    {
        self::assertPolicyFields($settings);
        $this->rbac->requirePermission($principal,'security.identity_policy.manage');
        $this->accounts->stepUp($principal,$password,$mfa);
        return $this->database->transaction(function(PDO $pdo)use($principal,$settings):array {
            SessionService::assertLive($pdo,$principal);
            $this->rbac->requirePermission($principal,'security.identity_policy.manage',$pdo);
            $before=$this->policy->current($pdo,true);
            $new=array_merge($before,$settings);
            $save=$pdo->prepare(<<<'SQL'
UPDATE auth_identity_policy SET external_login_enabled=:login,linking_enabled=:link,
 registration_enabled=:register,updated_at=clock_timestamp(),updated_by=:actor WHERE id=1
SQL);
            $save->execute(['login'=>$new['external_login_enabled']?'true':'false',
                'link'=>$new['linking_enabled']?'true':'false','register'=>$new['registration_enabled']?'true':'false',
                'actor'=>$principal['user']['id']]);
            if ($before['external_login_enabled'] && !$new['external_login_enabled']) {
                // Stop already issued external sessions and pending external MFA, but retain local fallback.
                $pdo->exec("UPDATE auth_sessions SET revoked_at=clock_timestamp() WHERE auth_method='external' AND revoked_at IS NULL");
                $pdo->exec('DELETE FROM auth_oidc_pending_mfa');
                $pdo->exec("DELETE FROM auth_oidc_transactions WHERE purpose='login'");
            }
            $this->audit->record($pdo,$principal['user']['id'],'auth.identity.policy.updated','success','user',$principal['user']['id'],[
                // AuditLogger intentionally whitelists metadata keys; keep only non-secret fields.
                'method'=>'step_up','source'=>'skif4er',
                'reason'=>implode(',',array_keys($settings)),
            ]);
            return $this->policy->current($pdo);
        });
    }

    /** @param array<string,mixed> $principal */
    public function updateIdentity(array $principal,string $id,bool $enabled,string $password,?string $mfa):void
    {
        self::assertUuid($id);
        $this->rbac->requirePermission($principal,'security.identities.manage');
        $this->accounts->stepUp($principal,$password,$mfa);
        $this->database->transaction(function(PDO $pdo)use($principal,$id,$enabled):void {
            SessionService::assertLive($pdo,$principal);
            $this->rbac->requirePermission($principal,'security.identities.manage',$pdo);
            $owner=$pdo->prepare('SELECT user_id::text FROM auth_external_identities WHERE id=:id');
            $owner->execute(['id'=>$id]);$ownerId=$owner->fetchColumn();
            if(!is_string($ownerId))throw new HttpException(404,'Identity not found.','not_found');
            $pdo->prepare('SELECT 1 FROM users WHERE id=:id FOR UPDATE')->execute(['id'=>$ownerId]);
            $stmt=$pdo->prepare('SELECT e.id,e.enabled,e.user_id::text FROM auth_external_identities e WHERE e.id=:id AND e.user_id=:user FOR UPDATE');
            $stmt->execute(['id'=>$id,'user'=>$ownerId]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
            if(!is_array($row))throw new HttpException(404,'Identity not found.','not_found');
            if(!$enabled) $this->ensureAlternative($pdo,$id,$row['user_id']);
            if (SessionService::dbBool($row['enabled'])===$enabled) return;
            $pdo->prepare('UPDATE auth_external_identities SET enabled=:enabled WHERE id=:id')
                ->execute(['enabled'=>$enabled?'true':'false','id'=>$id]);
            $this->audit->record($pdo,$principal['user']['id'],$enabled?'auth.identity.enabled':'auth.identity.disabled',
                'success','user',$row['user_id'],['source'=>'skif4er','reason'=>substr(hash('sha256',$id),0,24)]);
        });
    }

    /** @param array<string,mixed> $principal */
    public function unlink(array $principal,string $id,string $password,?string $mfa):void
    {
        self::assertUuid($id);
        $this->rbac->requirePermission($principal,'security.identities.manage');
        $this->accounts->stepUp($principal,$password,$mfa);
        $this->database->transaction(function(PDO $pdo)use($principal,$id):void {
            SessionService::assertLive($pdo,$principal);
            $this->rbac->requirePermission($principal,'security.identities.manage',$pdo);
            $owner=$pdo->prepare('SELECT user_id::text FROM auth_external_identities WHERE id=:id');
            $owner->execute(['id'=>$id]);$ownerId=$owner->fetchColumn();
            if(!is_string($ownerId))throw new HttpException(404,'Identity not found.','not_found');
            $pdo->prepare('SELECT 1 FROM users WHERE id=:id FOR UPDATE')->execute(['id'=>$ownerId]);
            $stmt=$pdo->prepare('SELECT user_id::text FROM auth_external_identities WHERE id=:id AND user_id=:user FOR UPDATE');
            $stmt->execute(['id'=>$id,'user'=>$ownerId]);$user=$stmt->fetchColumn();
            if(!is_string($user))throw new HttpException(404,'Identity not found.','not_found');
            $this->ensureAlternative($pdo,$id,$user);
            $pdo->prepare('DELETE FROM auth_external_identities WHERE id=:id')->execute(['id'=>$id]);
            // FK cascade revokes/erases associated sessions; no provider credentials exposed.
            $this->audit->record($pdo,$principal['user']['id'],'auth.identity.admin_unlinked','success','user',$user,['source'=>'skif4er','reason'=>substr(hash('sha256',$id),0,24)]);
        });
    }

    private function ensureAlternative(PDO $pdo,string $id,string $user):void
    {
        // Serialize decisions with other identity management and account edits.
        $lock=$pdo->prepare('SELECT password_hash FROM users WHERE id=:user FOR UPDATE');
        $lock->execute(['user'=>$user]);$password=$lock->fetchColumn();
        if($password!==false && $password!==null) return;
        // An alternative must be usable by the currently pinned OIDC provider.
        // A historical binding to a different issuer is NOT a valid recovery method.
        $issuer=rtrim(\Cajeer\Servers\Config\EnvironmentLoader::getString('SKIF4ER_ID_ISSUER'),'/');
        if ($issuer==='' || !(new IdentityPolicy($this->database))->allows('login',$pdo))
            throw new HttpException(409,'Cannot remove the last sign-in method.','last_sign_in_method');
        $others=$pdo->prepare('SELECT 1 FROM auth_external_identities WHERE user_id=:user AND id<>:id AND issuer=:issuer AND enabled FOR UPDATE');
        $others->execute(['user'=>$user,'id'=>$id,'issuer'=>$issuer]);
        if(!$others->fetchColumn())throw new HttpException(409,'Cannot remove the last sign-in method.','last_sign_in_method');
    }

    /** @param array<string,mixed> $settings */
    private static function assertPolicyFields(array $settings):void
    {
        if($settings===[] || count(array_diff(array_keys($settings),['external_login_enabled','linking_enabled','registration_enabled']))!==0)
            throw new HttpException(422,'Invalid policy fields.','validation_failed');
        foreach($settings as $value) if(!is_bool($value))throw new HttpException(422,'Policy flags must be booleans.','validation_failed');
    }
    public static function assertUuid(string $id):void
    {
        if(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',$id)!==1)
            throw new HttpException(404,'Identity not found.','not_found');
    }
}
