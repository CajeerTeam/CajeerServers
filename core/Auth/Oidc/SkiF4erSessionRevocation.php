<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Auth\SsoTransactionLock;
use PDO;

/** Atomic revocation by a cryptographically verified OIDC Back-Channel Logout event. */
final class SkiF4erSessionRevocation
{
    public function __construct(private readonly DatabaseManager $database) {}

    /** @param array{issuer:string,subject:?string,sid:?string,jti_hash:string,expires:int,issued_at:int} $event */
    public function revokeVerified(array $event): void
    {
        $this->database->transaction(function(PDO $pdo)use($event):void {
            $pdo->prepare('DELETE FROM auth_oidc_logout_tokens WHERE expires_at<clock_timestamp()')->execute();
            $pdo->prepare('DELETE FROM auth_oidc_revoked_sids WHERE expires_at<clock_timestamp()')->execute();
            $pdo->prepare('DELETE FROM auth_oidc_revoked_subjects WHERE expires_at<clock_timestamp()')->execute();
            $record=$pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_logout_tokens(issuer,jti_hash,expires_at)
VALUES (:issuer,:jti,to_timestamp(:expires)) ON CONFLICT DO NOTHING
SQL);
            $record->execute(['issuer'=>$event['issuer'],'jti'=>$event['jti_hash'],'expires'=>$event['expires']]);
            if ($record->rowCount()!==1) return; // idempotent retries, no duplicate audit.
            // Lock in precisely the same order as the session issuer. This ensures
            // every in-flight callback either observes the marker or is revoked.
            SsoTransactionLock::lock($pdo,$event['issuer'],$event['subject'],$event['sid']);
            $sid=$event['sid']===null?null:hash('sha256',$event['sid']);
            if ($sid!==null) {
                // A just-started OIDC browser callback cannot issue a session for this ended sid.
                $pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_revoked_sids(issuer,sid_hash,expires_at)
VALUES (:issuer,:sid,clock_timestamp() + interval '12 hours')
ON CONFLICT (issuer,sid_hash) DO UPDATE SET expires_at=GREATEST(auth_oidc_revoked_sids.expires_at,EXCLUDED.expires_at)
SQL)->execute(['issuer'=>$event['issuer'],'sid'=>$sid]);
            }
            // A sub+sid logout only terminates one provider session, not the user.
            // Subject-wide replay protection applies to sub-only logout events.
            if ($event['subject']!==null && $sid===null) {
                $pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_revoked_subjects(issuer,subject,logout_issued_at,expires_at)
VALUES (:issuer,:subject,to_timestamp(:issued),clock_timestamp() + interval '12 hours')
ON CONFLICT (issuer,subject) DO UPDATE
 SET logout_issued_at=GREATEST(auth_oidc_revoked_subjects.logout_issued_at,EXCLUDED.logout_issued_at),
 expires_at=GREATEST(auth_oidc_revoked_subjects.expires_at,EXCLUDED.expires_at)
SQL)->execute(['issuer'=>$event['issuer'],'subject'=>$event['subject'],'issued'=>$event['issued_at']]);
            }
            $sql=<<<'SQL'
UPDATE auth_sessions s SET revoked_at=clock_timestamp()
FROM auth_external_identities e
WHERE s.external_identity_id=e.id AND e.issuer=:issuer
  AND s.revoked_at IS NULL AND s.expires_at>clock_timestamp()
SQL;
            $params=['issuer'=>$event['issuer']];
            if ($event['subject']!==null) { $sql.=' AND e.subject=:subject'; $params['subject']=$event['subject']; }
            if ($sid!==null) { $sql.=' AND s.provider_sid_hash=:sid'; $params['sid']=$sid; }
            $pdo->prepare($sql)->execute($params);
            // Record the incident as a provider event, never as a privileged local user action.
            $pdo->prepare(<<<'SQL'
INSERT INTO audit_log(actor_type,actor_id,action,target_type,target_id,result,payload)
VALUES ('system',NULL,'auth.external.backchannel_logout','session',NULL,'success',CAST(:payload AS jsonb))
SQL)->execute(['payload'=>json_encode(['issuer'=>$event['issuer'],
                'scope'=>$sid!==null?'provider_session':'subject'],JSON_THROW_ON_ERROR)]);
        });
    }
}
