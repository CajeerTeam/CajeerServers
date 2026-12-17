<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\SessionService;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Security\TwoFactorManager;
use Cajeer\Servers\Security\RateLimiter;
use PDO;

/** Live account operations. Never identify an existing user by OIDC email. */
final class SkiF4erAccounts
{
    public const LINK_COOKIE = '__Host-cajeer_oidc_link';

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly AuthenticationService $auth,
        private readonly TwoFactorManager $twoFactor,
        private readonly RateLimiter $limiter,
        private readonly IdentityPolicy $policy,
    ) {}

    public static function registrationEnabled(): bool
    {
        return EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false') === 'true'
            && EnvironmentLoader::getString('SKIF4ER_ID_AUTO_REGISTER','false') === 'true';
    }

    /** @param array<string,mixed> $principal */
    public function list(array $principal): array
    {
        if (($principal['mode']??null) !== 'session') throw SessionService::unauthorized();
        $stmt=$this->database->connection()->prepare('SELECT id::text,issuer,subject,enabled,created_at::text FROM auth_external_identities WHERE user_id=:user ORDER BY created_at DESC LIMIT 20');
        $stmt->execute(['user'=>$principal['user']['id']]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn(array $r): array => ['id'=>$r['id'],'issuer'=>$r['issuer'],
            'subject'=>$r['subject'],'enabled'=>SessionService::dbBool($r['enabled']),'created_at'=>$r['created_at']],$rows);
    }

    /** Re-authenticate with a *local password* and local MFA inside a locked transaction.
     * Passwordless users cannot bypass the credential step through stale OIDC sessions.
     * @param array<string,mixed> $principal
     */
    public function stepUp(array $principal, string $password, ?string $mfa): void
    {
        if (strlen($password) < 1 || strlen($password) > 1024) throw self::denied();
        $result=$this->database->transaction(function(PDO $pdo) use($principal,$password,$mfa): string {
            SessionService::assertLive($pdo,$principal);
            // Only invalid confirmations count toward the persistent abuse budget;
            // otherwise normal administration would lock operators out after five actions.
            $category='auth.external.account.stepup';$id=$principal['user']['id'];
            if (!$this->limiter->allowed($pdo,$category,$id,5)) return 'limited';
            $stmt=$pdo->prepare('SELECT password_hash,two_factor_enabled FROM users WHERE id=:id AND is_active FOR UPDATE');
            $stmt->execute(['id'=>$id]);
            $user=$stmt->fetch(PDO::FETCH_ASSOC);
            $passwordOk=is_array($user) && is_string($user['password_hash']) && password_verify($password,$user['password_hash']);
            $mfaOk=$passwordOk && (!SessionService::dbBool($user['two_factor_enabled']) || $this->twoFactor->verifyLogin($pdo,$id,$mfa));
            if (!$passwordOk || !$mfaOk) {
                // Failure is committed; returning an error from this closure without
                // throwing prevents rolling back the durable limiter hit.
                return $this->limiter->hit($pdo,$category,$id,5,900)?'denied':'limited';
            }
            return 'ok';
        });
        if ($result==='limited') throw new HttpException(429,'Too many security confirmations.','rate_limited',['Retry-After'=>'900']);
        if ($result!=='ok') throw self::denied();
    }

    /** @param array<string,mixed> $principal @return array{url:string,cookie:string} */
    public function beginLink(array $principal, SkiF4erFlow $flow, string $password, ?string $mfa): array
    {
        $this->auth->assertInstalled();
        if (!$this->policy->allows('link')) throw new HttpException(403,'External account linking disabled.','identity_policy_denied');
        $this->stepUp($principal,$password,$mfa);
        $begin=$flow->begin((string)($_SERVER['REMOTE_ADDR']??'unknown'),'link');
        $browser=OidcTokenVerifier::b64(random_bytes(32));
        $this->database->transaction(function(PDO $pdo) use($principal,$begin,$browser): void {
            SessionService::assertLive($pdo,$principal);
            $pdo->prepare('DELETE FROM auth_oidc_link_requests WHERE expires_at<clock_timestamp()')->execute();
            // Permanently mark this OAuth state as link-only until it is consumed.
            $mark=$pdo->prepare("UPDATE auth_oidc_transactions SET purpose='link' WHERE state_digest=:state AND purpose='login' AND expires_at>clock_timestamp()");
            $mark->execute(['state'=>$begin['state_digest']]);
            if ($mark->rowCount()!==1) throw self::denied();
            $stmt=$pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_link_requests(state_digest,browser_digest,user_id,session_id,expires_at)
VALUES (:state,:browser,:user,:session,clock_timestamp() + interval '5 minutes')
SQL);
            $stmt->execute(['state'=>$begin['state_digest'],'browser'=>hash('sha256',$browser),
                'user'=>$principal['user']['id'],'session'=>$principal['id']]);
        });
        return ['url'=>$begin['authorization_url'],'cookie'=>self::LINK_COOKIE.'='.$browser.'; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=300',
            'state_cookie'=>$begin['state_cookie']];
    }

    public function isLinkState(string $state): bool
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D',$state)!==1) return false;
        $stmt=$this->database->connection()->prepare("SELECT 1 FROM auth_oidc_transactions WHERE state_digest=:state AND purpose='link'");
        $stmt->execute(['state'=>hash('sha256',$state)]);
        return (bool)$stmt->fetchColumn();
    }

    /** Claim pending link atomically, then bind *only* the signed (issuer,subject).
     * Duplicate bindings and concurrent operations fail closed; never merge by email.
     */
    public function completeLink(string $state, ?string $browser, VerifiedExternalIdentity $proof): void
    {
        if (!self::validCookie($browser) || !$proof->isFresh(time())) throw self::denied();
        $this->database->transaction(function(PDO $pdo) use($state,$browser,$proof): void {
            $stmt=$pdo->prepare(<<<'SQL'
DELETE FROM auth_oidc_link_requests
WHERE state_digest=:state AND browser_digest=:browser AND expires_at>clock_timestamp()
RETURNING user_id::text,session_id::text
SQL);
            $stmt->execute(['state'=>hash('sha256',$state),'browser'=>hash('sha256',$browser)]);
            $row=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !$this->policy->allows('link',$pdo,true)) throw self::denied();
            $pdo->prepare('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))')
                ->execute(['lock'=>'skif4er-link:'.$row['user_id'].':'.$proof->issuer]);
            $user=$pdo->prepare('SELECT id FROM users WHERE id=:id AND is_active FOR UPDATE');
            $user->execute(['id'=>$row['user_id']]);
            if (!$user->fetchColumn()) throw self::denied();
            $live=$pdo->prepare(<<<'SQL'
SELECT 1 FROM auth_sessions s WHERE s.id=:session AND s.user_id=:user
  AND s.revoked_at IS NULL AND s.expires_at>clock_timestamp()
  AND (s.external_identity_id IS NULL OR EXISTS (SELECT 1 FROM auth_external_identities e WHERE e.id=s.external_identity_id AND e.enabled))
FOR UPDATE
SQL);
            $live->execute(['session'=>$row['session_id'],'user'=>$row['user_id']]);
            if (!$live->fetchColumn()) throw self::denied();
            $already=$pdo->prepare('SELECT 1 FROM auth_external_identities WHERE user_id=:user AND issuer=:issuer');
            $already->execute(['user'=>$row['user_id'],'issuer'=>$proof->issuer]);
            if ($already->fetchColumn()) throw new HttpException(409,'Provider is already linked.','conflict');
            $stmt=$pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:user,:issuer,:subject)');
            $stmt->execute(['user'=>$row['user_id'],'issuer'=>$proof->issuer,'subject'=>$proof->subject]);
            $this->audit($pdo,$row['user_id'],'auth.external.linked');
        });
    }

    /** @param array<string,mixed> $principal */
    public function unlink(array $principal, string $id, string $password, ?string $mfa): bool
    {
        if (preg_match('/^[0-9a-f-]{36}$/iD',$id)!==1) throw new HttpException(404,'Not found.','not_found');
        // Step-up must be freshly completed for this request, not inherited from a login.
        $this->stepUp($principal,$password,$mfa);
        return $this->database->transaction(function(PDO $pdo) use($principal,$id): bool {
            SessionService::assertLive($pdo,$principal);
            $stmt=$pdo->prepare('SELECT id FROM auth_external_identities WHERE id=:id AND user_id=:user FOR UPDATE');
            $stmt->execute(['id'=>$id,'user'=>$principal['user']['id']]);
            if (!$stmt->fetchColumn()) throw new HttpException(404,'Not found.','not_found');
            $pdo->prepare('DELETE FROM auth_external_identities WHERE id=:id AND user_id=:user')
                ->execute(['id'=>$id,'user'=>$principal['user']['id']]);
            // auth_sessions.external_identity_id FK ON DELETE CASCADE removes every linked session.
            $this->audit($pdo,$principal['user']['id'],'auth.external.unlinked');
            return true;
        });
    }

    /** When registration policy permits it, provision a brand new OIDC-only local account.
     * Existing emails and identities are never merged. Password remains SQL NULL.
     */
    public function registerIfEligible(VerifiedExternalIdentity $proof, string $address = 'unknown'): bool
    {
        if (!self::registrationEnabled() || !$proof->isFresh(time()) || $proof->verifiedEmail===null || !$this->policy->allows('register')) return false;
        $result=$this->database->transaction(function(PDO $pdo) use($proof,$address): bool|string {
            if (!$this->policy->allows('register',$pdo,true)) return false;
            $pdo->prepare('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))')
                ->execute(['lock'=>'skif4er-email:'.$proof->verifiedEmail]);
            $pdo->prepare('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))')
                ->execute(['lock'=>'skif4er-subject:'.$proof->issuer.':'.$proof->subject]);
            $existing=$pdo->prepare('SELECT 1 FROM auth_external_identities WHERE issuer=:issuer AND subject=:subject');
            $existing->execute(['issuer'=>$proof->issuer,'subject'=>$proof->subject]);
            if ($existing->fetchColumn()) return false;
            // Every attempted new-account creation is bounded by an IP-scoped
            // durable limiter. A rejected limit remains committed, not rolled back.
            if (!$this->limiter->hit($pdo,'auth.external.register',($address!==''?$address:'unknown'),10,3600)) return 'limited';
            $check=$pdo->prepare('SELECT 1 FROM users WHERE lower(email)=:email LIMIT 1');
            $check->execute(['email'=>$proof->verifiedEmail]);
            if ($check->fetchColumn()) throw self::denied();
            $name=$proof->displayName ?? explode('@',$proof->verifiedEmail,2)[0];
            $stmt=$pdo->prepare('INSERT INTO users(email,name,password_hash) VALUES (:email,:name,NULL) RETURNING id::text');
            $stmt->execute(['email'=>$proof->verifiedEmail,'name'=>$name]);
            $id=$stmt->fetchColumn();
            if (!is_string($id)) throw new \RuntimeException('External registration failed.');
            $stmt=$pdo->prepare('INSERT INTO auth_external_identities(user_id,issuer,subject) VALUES (:user,:issuer,:subject)');
            $stmt->execute(['user'=>$id,'issuer'=>$proof->issuer,'subject'=>$proof->subject]);
            // No roles, workspace memberships, privileged grants or API tokens are created.
            $this->audit($pdo,$id,'auth.external.registered');
            return true;
        });
        if ($result==='limited') throw new HttpException(429,'Too many registration attempts.','registration_rate_limited',['Retry-After'=>'3600']);
        return $result===true;
    }

    public static function linkCookieFromHeader(string $header): ?string
    {
        if (strlen($header)>8192) return null;
        $found=null;
        foreach(explode(';',$header) as $part) {
            $parts=explode('=',trim($part),2);
            if(count($parts)!==2 || $parts[0]!==self::LINK_COOKIE) continue;
            if($found!==null || !self::validCookie($parts[1])) return null;
            $found=$parts[1];
        }
        return $found;
    }
    public static function clearLinkCookie(): string
    { return self::LINK_COOKIE.'=; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT'; }
    private static function validCookie(?string $value): bool
    { return is_string($value) && preg_match('/^[A-Za-z0-9_-]{43}$/D',$value)===1; }
    private static function denied(): HttpException
    { return new HttpException(403,'Re-authentication or external identity was not accepted.','identity_confirmation_failed'); }
    private function audit(PDO $pdo,string $user,string $event): void
    {
        $stmt=$pdo->prepare("INSERT INTO audit_log(actor_type,actor_id,action,target_type,target_id,result,payload) VALUES ('user',:user,:action,'user',:target,'success','{}'::jsonb)");
        $stmt->execute(['user'=>$user,'action'=>$event,'target'=>$user]);
    }
}
