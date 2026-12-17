<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth;

use Cajeer\Servers\Config\ConfigRepository;
use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Installer\InstallState;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Security\TwoFactorManager;
use Cajeer\Servers\Security\RateLimiter;
use Cajeer\Servers\Security\ApiToken;
use Cajeer\Servers\Security\CsrfProtection;
use PDO;
use RuntimeException;

/** PostgreSQL-backed, fail-closed authentication and self-service credential management. */
final class AuthenticationService
{
    public const TOKEN_SCOPES = ['profile:read', 'sessions:read', 'tokens:read'];
    private readonly SessionService $sessions;
    private const MAX_TOKEN_SECONDS = 2592000;

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly ConfigRepository $config,
        private readonly InstallState $state,
        private readonly SessionCookie $cookie,
        private readonly ?TwoFactorManager $twoFactor = null,
        private readonly ?RateLimiter $rateLimiter = null,
    ) { $this->sessions = new SessionService($cookie, $twoFactor); }

    public function cookie(): SessionCookie { return $this->cookie; }

    public function assertInstalled(): void
    {
        if ((string) $this->config->get('app.env', 'production') === 'production'
            && !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
            throw new HttpException(403, 'HTTPS is required for authentication.', 'https_required');
        }
        if (!$this->state->isInstalled()) {
            throw new HttpException(503, 'Authentication is unavailable until installation is complete.', 'not_installed');
        }
        if ($this->database->driver() !== 'pgsql') {
            throw new HttpException(503, 'Authentication storage is unavailable.', 'auth_storage_unavailable');
        }
    }

    /** @return array{user:array<string,string>,cookie:string,csrf_token:string,expires_in:int} */
    public function login(string $email, string $password, string $clientAddress, ?string $mfaCode = null): array
    {
        $this->assertInstalled();
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || strlen($password) > 1024) {
            throw self::unauthorized();
        }
        // Rate limits are bound to an HMAC of the address and canonical email;
        // do not trust unconfigured X-Forwarded-For headers.
        $key = hash_hmac('sha256', $email . "\0" . $clientAddress, $this->appKey());
        return $this->database->transaction(function (PDO $pdo) use ($key, $email, $password, $mfaCode, $clientAddress): array {
            if ($this->rateLimiter !== null && !$this->rateLimiter->hit($pdo, 'login.ip', $clientAddress, 30, 900)) {
                return ['ip_limited' => true];
            }
            if (!$this->lockLoginAttempts($pdo, $key)) return ['ip_limited' => true];
            $stmt = $pdo->prepare('SELECT id::text, email, name, password_hash, is_active, two_factor_enabled FROM users WHERE lower(email) = :email LIMIT 1 FOR UPDATE');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            static $dummyHash = null;
            $dummyHash ??= password_hash('dummy-nonexistent-user-password', PASSWORD_ARGON2ID);
            $valid = password_verify($password, is_array($user) && is_string($user['password_hash']) ? $user['password_hash'] : $dummyHash);
            $session = $valid && is_array($user) ? $this->sessions->issue($pdo, $user, $mfaCode, $this->appKey()) : null;
            if ($session === null) {
                $this->failedLogin($pdo, $key, 'password');
                return ['rejected' => true];
            }
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_ARGON2ID)) {
                $rehash = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $rehash->execute(['hash' => password_hash($password, PASSWORD_ARGON2ID), 'id' => $user['id']]);
            }
            $pdo->prepare('DELETE FROM auth_login_attempts WHERE subject_hash = :hash')->execute(['hash' => $key]);
            return $session;
        }, 2) ?: throw new RuntimeException('Login failed.');
    }

    /** Reject without leaking whether a given account exists. */
    public function loginOrReject(string $email, string $password, string $clientAddress, ?string $mfaCode = null): array
    {
        $result = $this->login($email, $password, $clientAddress, $mfaCode);
        if (($result['ip_limited'] ?? false) === true) throw new HttpException(429, 'Too many login attempts.', 'login_rate_limited', ['Retry-After' => '900']);
        if (($result['rejected'] ?? false) === true) throw self::unauthorized();
        return $result;
    }

    /** Internal only: an adapter must verify the external protocol before calling this.
     * No email matching, automatic provisioning, external roles, or externally asserted MFA.
     * MFA retry is available only to server-held, browser-bound and rate-limited OIDC tickets.
     */
    public function loginVerifiedExternal(VerifiedExternalIdentity $identity, string $clientAddress, ?string $mfaCode = null, bool $mfaRetry = false): array
    {
        $this->assertInstalled();
        if (!$identity->isFresh(time())) throw self::unauthorized();
        $key = hash_hmac('sha256', "external\0" . $identity->issuer . "\0" . $identity->subject, $this->appKey());
        $result = $this->database->transaction(function (PDO $pdo) use ($identity, $clientAddress, $mfaCode, $key, $mfaRetry): array {
            if ($this->rateLimiter !== null && !$this->rateLimiter->hit($pdo, 'login.ip', $clientAddress, 30, 900)) return ['ip_limited'=>true];
            if (!$this->lockLoginAttempts($pdo, $key)) return ['ip_limited'=>true];
            // Resolve only by the provider's stable issuer + subject. Lock user before binding.
            $lookup=$pdo->prepare('SELECT id::text,user_id::text FROM auth_external_identities WHERE issuer=:issuer AND subject=:subject AND enabled');
            $lookup->execute(['issuer'=>$identity->issuer,'subject'=>$identity->subject]);
            $binding=$lookup->fetch(PDO::FETCH_ASSOC);
            $user=false;
            if (is_array($binding)) {
                $stmt=$pdo->prepare('SELECT id::text,email,name,is_active,two_factor_enabled FROM users WHERE id=:id FOR UPDATE');
                $stmt->execute(['id'=>$binding['user_id']]);
                $user=$stmt->fetch(PDO::FETCH_ASSOC);
                $lock=$pdo->prepare('SELECT 1 FROM auth_external_identities WHERE id=:id AND user_id=:user AND issuer=:issuer AND subject=:subject AND enabled FOR UPDATE');
                $lock->execute(['id'=>$binding['id'],'user'=>$binding['user_id'],'issuer'=>$identity->issuer,'subject'=>$identity->subject]);
                if (!$lock->fetchColumn()) $user=false;
            }
            if (!is_array($user) || !self::dbBool($user['is_active']) || !$identity->isFresh(time())) {
                $this->failedLogin($pdo,$key,'external'); return ['rejected'=>true];
            }
            $consume=$pdo->prepare('INSERT INTO auth_external_assertions (issuer,assertion_digest,expires_at) VALUES (:issuer,:digest,to_timestamp(:expires)) ON CONFLICT DO NOTHING');
            $consume->execute(['issuer'=>$identity->issuer,'digest'=>$identity->assertionDigest,'expires'=>$identity->exchangeExpiresAt()]);
            if ($consume->rowCount() !== 1) { $this->failedLogin($pdo,$key,'external'); return ['rejected'=>true]; }
            $session=$this->sessions->issue($pdo,$user,$mfaCode,$this->appKey(),$binding['id'],$identity->providerSessionId,$identity->issuedAt);
            if ($session === null) {
                // A failed *local* MFA challenge must not burn the already verified
                // external identity proof: the browser-bound pending challenge can retry.
                // The attempt is still recorded and rate limited, and a successful
                // issuance inserts the digest once to prevent assertion replay.
                if ($mfaRetry) {
                    $pdo->prepare('DELETE FROM auth_external_assertions WHERE issuer=:issuer AND assertion_digest=:digest')
                        ->execute(['issuer'=>$identity->issuer,'digest'=>$identity->assertionDigest]);
                }
                $this->failedLogin($pdo,$key,'external'); return ['rejected'=>true];
            }
            $pdo->prepare('DELETE FROM auth_login_attempts WHERE subject_hash=:hash')->execute(['hash'=>$key]);
            return $session;
        }, $this->database->connection()->inTransaction() ? 1 : 2);
        if (($result['ip_limited'] ?? false) === true) throw new HttpException(429,'Too many login attempts.','login_rate_limited',['Retry-After'=>'900']);
        if (($result['rejected'] ?? false) === true) throw self::unauthorized();
        return $result;
    }

    /** Determine whether a freshly verified, pre-linked external identity requires local MFA.
     * This is an internal server-side check, not an account-discovery endpoint.
     */
    public function externalRequiresMfa(VerifiedExternalIdentity $identity): bool
    {
        $this->assertInstalled();
        if (!$identity->isFresh(time())) throw self::unauthorized();
        $stmt=$this->database->connection()->prepare(<<<'SQL'
SELECT u.two_factor_enabled FROM auth_external_identities e
JOIN users u ON u.id=e.user_id
WHERE e.issuer=:issuer AND e.subject=:subject AND e.enabled AND u.is_active
SQL);
        $stmt->execute(['issuer'=>$identity->issuer,'subject'=>$identity->subject]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw self::unauthorized();
        return self::dbBool($row['two_factor_enabled']);
    }

    /** Serialize even the first attempt for an unknown identity. */
    private function lockLoginAttempts(PDO $pdo, string $key): bool
    {
        $guard=$pdo->prepare(<<<'SQL'
INSERT INTO auth_login_attempts (subject_hash,failed_count,window_started) VALUES (:hash,0,clock_timestamp())
ON CONFLICT (subject_hash) DO UPDATE SET subject_hash=EXCLUDED.subject_hash
RETURNING locked_until > clock_timestamp() AS locked
SQL);
        $guard->execute(['hash'=>$key]);
        $row=$guard->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new RuntimeException('Login attempt lock unavailable.');
        return !self::dbBool($row['locked'] ?? false);
    }

    private function failedLogin(PDO $pdo, string $key, string $method): void
    {
        $failure=$pdo->prepare(<<<'SQL'
UPDATE auth_login_attempts SET
 failed_count=CASE WHEN window_started < clock_timestamp()-interval '15 minutes' THEN 1 ELSE failed_count+1 END,
 window_started=CASE WHEN window_started < clock_timestamp()-interval '15 minutes' THEN clock_timestamp() ELSE window_started END,
 locked_until=CASE WHEN window_started < clock_timestamp()-interval '15 minutes' THEN NULL WHEN failed_count+1>=6 THEN clock_timestamp()+interval '15 minutes' ELSE NULL END
WHERE subject_hash=:hash
SQL);
        $failure->execute(['hash'=>$key]);
        $this->audit($pdo,null,'auth.login.failed','denied',payload:['auth_method'=>$method]);
    }

    /** @return array{mode:string,user:array<string,string>,id:string,scopes:list<string>,csrf_hash?:string} */
    public function authenticate(HttpRequest $request, array $scopes = [], bool $sessionOnly = false): array
    {
        $this->assertInstalled();
        $authorization = $request->header('Authorization');
        if ($authorization !== null) {
            if ($sessionOnly || preg_match('/^Bearer (at1\.[^\s]{1,160})$/iD', $authorization, $match) !== 1) {
                throw self::unauthorized();
            }
            return $this->bearer($match[1], $scopes);
        }
        return $this->sessions->authenticate($this->database->connection(), $request);
    }

    /** @return array{mode:string,user:array<string,string>,id:string,scopes:list<string>} */
    private function bearer(string $raw, array $required): array
    {
        $id = TokenCodec::parse($raw, 'at1');
        if ($id === null) throw self::unauthorized();
        $stmt = $this->database->connection()->prepare(<<<'SQL'
SELECT t.id::text AS token_id, t.token_hash, t.scopes::text, t.mfa_verified, u.id::text AS user_id, u.email, u.name, u.is_active, u.two_factor_enabled
FROM api_tokens t JOIN users u ON u.id = t.user_id
WHERE t.id = :id AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > now())
SQL);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !self::dbBool($row['is_active']) || (self::dbBool($row['two_factor_enabled']) && !self::dbBool($row['mfa_verified'])) || !TokenCodec::validHash((string) $row['token_hash'], $raw)) {
            throw self::unauthorized();
        }
        $scopes = json_decode((string) $row['scopes'], true);
        if (!is_array($scopes) || !array_is_list($scopes)) throw self::unauthorized();
        foreach ($scopes as $scope) { if (!is_string($scope)) throw self::unauthorized(); }
        if (array_diff($scopes, self::TOKEN_SCOPES)) throw self::unauthorized();
        ApiToken::authorize($scopes, $required);
        $this->database->connection()->prepare("UPDATE api_tokens SET last_used_at = now() WHERE id = :id AND (last_used_at IS NULL OR last_used_at < now() - interval '5 minutes')")->execute(['id' => $id]);
        return ['mode' => 'token', 'id' => $id, 'user' => $this->publicUser($row, 'user_id'), 'scopes' => $scopes];
    }

    /** @param array<string,mixed> $principal */
    public function requireCsrf(HttpRequest $request, array $principal): void
    {
        if (($principal['mode'] ?? '') !== 'session') throw self::unauthorized();
        $token = $request->header('X-CSRF-Token', '');
        CsrfProtection::verify((string) ($principal['csrf_hash'] ?? ''), $token);
        $this->requireSameOrigin($request);
    }

    /** Cross-site browser requests are rejected even before user credentials are checked. */
    public function requireSameOrigin(HttpRequest $request): void
    {
        if ((string) $this->config->get('app.env', 'production') === 'production'
            && !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
            throw new HttpException(403, 'HTTPS is required for authentication.', 'https_required');
        }
        if (strtolower($request->header('Sec-Fetch-Site', '')) === 'cross-site') {
            throw new HttpException(403, 'Cross-origin request rejected.', 'origin_forbidden');
        }
        $origin = $request->header('Origin') ?? $request->header('Referer');
        if ($origin === null) return; // Non-browser JSON clients do not send an Origin.
        $expected = parse_url((string) $this->config->get('app.url', ''));
        $actual = parse_url($origin);
        $port = static fn (array $url): int => (int) ($url['port'] ?? (($url['scheme'] ?? '') === 'https' ? 443 : 80));
        if (!is_array($expected) || !is_array($actual)
            || strtolower($expected['scheme'] ?? '') !== strtolower($actual['scheme'] ?? '')
            || strtolower($expected['host'] ?? '') !== strtolower($actual['host'] ?? '')
            || $port($expected) !== $port($actual)
            || isset($actual['user']) || isset($actual['pass'])) {
            throw new HttpException(403, 'Cross-origin request rejected.', 'origin_forbidden');
        }
    }

    /** Stable per-session CSRF token: parallel tabs must not invalidate one another.
     * Legacy sessions upgrade their stored hash on the first authenticated fetch.
     */
    public function csrfToken(HttpRequest $request, array $principal): string
    {
        $this->onlySession($principal);
        $raw = $this->cookie->read($request);
        if (!is_string($raw) || TokenCodec::parse($raw, 'cs1') !== $principal['id']) throw self::unauthorized();
        $csrf = TokenCodec::csrf($raw, $this->appKey());
        $hash = TokenCodec::digest($csrf);
        if (hash_equals((string) ($principal['csrf_hash'] ?? ''), $hash)) return $csrf;
        // Check the live session, including its credential, before migrating a legacy hash.
        $stmt = $this->database->connection()->prepare('UPDATE auth_sessions SET csrf_hash = :hash WHERE id = :id AND secret_hash = :secret AND revoked_at IS NULL AND expires_at > now()');
        $stmt->execute(['hash' => $hash, 'id' => $principal['id'], 'secret' => TokenCodec::digest($raw)]);
        if ($stmt->rowCount() !== 1) throw self::unauthorized();
        return $csrf;
    }

    /** Rotate the password and invalidate every session and API token atomically. */
    public function changePassword(array $principal, string $current, string $replacement): void
    {
        $this->onlySession($principal);
        if (strlen($current) > 1024 || strlen($replacement) < 14 || strlen($replacement) > 1024) {
            throw new HttpException(422, 'New password must contain between 14 and 1024 bytes.', 'validation_failed');
        }
        $this->database->transaction(function (PDO $pdo) use ($principal, $current, $replacement): void {
            $this->assertLiveSession($pdo, $principal);
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id AND is_active = true FOR UPDATE');
            $stmt->execute(['id' => $principal['user']['id']]);
            $oldHash = $stmt->fetchColumn();
            if (!is_string($oldHash) || !password_verify($current, $oldHash)) {
                throw new HttpException(403, 'Current password is incorrect.', 'invalid_current_password');
            }
            if (password_verify($replacement, $oldHash)) {
                throw new HttpException(422, 'New password must differ from the current password.', 'validation_failed');
            }
            $update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute(['hash' => password_hash($replacement, PASSWORD_ARGON2ID), 'id' => $principal['user']['id']]);
            $pdo->prepare('UPDATE auth_sessions SET revoked_at = now() WHERE user_id = :id AND revoked_at IS NULL')->execute(['id' => $principal['user']['id']]);
            $pdo->prepare('UPDATE api_tokens SET revoked_at = now() WHERE user_id = :id AND revoked_at IS NULL')->execute(['id' => $principal['user']['id']]);
            \Cajeer\Servers\Security\GrantRevocation::revoke($pdo, $principal['user']['id']);
            $this->audit($pdo, $principal['user']['id'], 'auth.password.changed', 'success', 'user', $principal['user']['id']);
        });
    }

    /** @param array<string,mixed> $principal */
    public function logout(array $principal): void
    {
        $this->onlySession($principal);
        $this->database->transaction(function (PDO $pdo) use ($principal): void {
            $stmt = $pdo->prepare('UPDATE auth_sessions SET revoked_at = now() WHERE id = :id AND user_id = :user AND revoked_at IS NULL');
            $stmt->execute(['id' => $principal['id'], 'user' => $principal['user']['id']]);
            if ($stmt->rowCount() !== 1) throw self::unauthorized();
            $this->audit($pdo, $principal['user']['id'], 'auth.logout', 'success', 'session', $principal['id']);
        });
    }

    /** @param array<string,mixed> $principal @return list<array<string,mixed>> */
    public function sessions(array $principal): array
    {
        $stmt = $this->database->connection()->prepare("SELECT id::text, created_at::text, last_seen_at::text, expires_at::text, auth_method, authenticated_at::text, mfa_verified FROM auth_sessions WHERE user_id = :user AND revoked_at IS NULL AND expires_at > now() ORDER BY created_at DESC LIMIT 100");
        $stmt->execute(['user' => $principal['user']['id']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => $r['id'], 'created_at' => $r['created_at'], 'last_seen_at' => $r['last_seen_at'],
            'expires_at' => $r['expires_at'], 'current' => $r['id'] === $principal['id'],
            'auth_method' => $r['auth_method'], 'authenticated_at' => $r['authenticated_at'], 'mfa_verified' => self::dbBool($r['mfa_verified']), 'auth_level' => self::dbBool($r['mfa_verified']) ? 'mfa' : 'single_factor',
        ], $rows);
    }

    /** Revoke every other browser session (local and external), keeping the current
     * credential live. When MFA is enabled, require a fresh single-use local code.
     * CSRF and same-origin checks are enforced by the controller.
     */
    public function revokeOtherSessions(array $principal, ?string $mfaCode): int
    {
        $this->onlySession($principal);
        $this->assertInstalled();
        if ($this->rateLimiter !== null) {
            $allowed=$this->database->transaction(fn(PDO $pdo):bool => $this->rateLimiter->hit(
                $pdo,'auth.sessions.revoke_others',$principal['user']['id'],8,900));
            if (!$allowed) throw new HttpException(429,'Too many security confirmations.','rate_limited',['Retry-After'=>'900']);
        }
        return $this->database->transaction(function(PDO $pdo)use($principal,$mfaCode):int {
            SessionService::assertLive($pdo,$principal);
            $guard=$pdo->prepare('SELECT two_factor_enabled FROM users WHERE id=:user AND is_active FOR UPDATE');
            $guard->execute(['user'=>$principal['user']['id']]);
            if (self::dbBool($guard->fetchColumn()) && ($this->twoFactor===null
                || !$this->twoFactor->verifyLogin($pdo,$principal['user']['id'],$mfaCode))) {
                throw new HttpException(403,'A fresh local MFA code is required.','mfa_confirmation_required');
            }
            $stmt=$pdo->prepare('UPDATE auth_sessions SET revoked_at=clock_timestamp() WHERE user_id=:user AND id<>:current AND revoked_at IS NULL');
            $stmt->execute(['user'=>$principal['user']['id'],'current'=>$principal['id']]);
            $count=$stmt->rowCount();
            $this->audit($pdo,$principal['user']['id'],'auth.sessions.revoked_others','success','session',$principal['id'],['count'=>$count]);
            return $count;
        });
    }

    /** @param array<string,mixed> $principal */
    public function revokeSession(array $principal, string $sessionId): bool
    {
        $this->onlySession($principal);
        return $this->database->transaction(function (PDO $pdo) use ($principal, $sessionId): bool {
            $this->assertLiveSession($pdo, $principal);
            $stmt = $pdo->prepare('UPDATE auth_sessions SET revoked_at = now() WHERE id = :id AND user_id = :user AND revoked_at IS NULL');
            $stmt->execute(['id' => $sessionId, 'user' => $principal['user']['id']]);
            if ($stmt->rowCount() !== 1) throw new HttpException(404, 'Session not found.', 'not_found');
            $this->audit($pdo, $principal['user']['id'], 'auth.session.revoked', 'success', 'session', $sessionId);
            return $sessionId === $principal['id'];
        });
    }

    /** @param array<string,mixed> $principal @param list<string> $scopes @return array<string,mixed> */
    public function createToken(array $principal, string $name, array $scopes, int $expiresIn): array
    {
        $this->onlySession($principal);
        if ($name === '' || strlen($name) > 100 || preg_match('/[\x00-\x1f\x7f]/', $name)
            || $expiresIn < 300 || $expiresIn > self::MAX_TOKEN_SECONDS
            || count($scopes) < 1) {
            throw new HttpException(422, 'Invalid API token settings.', 'validation_failed');
        }
        $scopes = ApiToken::validateScopes($scopes);
        return $this->database->transaction(function (PDO $pdo) use ($principal, $name, $scopes, $expiresIn): array {
            $this->assertLiveSession($pdo, $principal);
            $lock = $pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $principal['user']['id']]);
            if (!$lock->fetchColumn()) throw self::unauthorized();
            $count = $pdo->prepare('SELECT count(*) FROM api_tokens WHERE user_id = :user AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > now())');
            $count->execute(['user' => $principal['user']['id']]);
            if ((int) $count->fetchColumn() >= 25) throw new HttpException(409, 'Too many active API tokens.', 'token_limit');
            $issued = TokenCodec::issue('at1');
            $stmt = $pdo->prepare("INSERT INTO api_tokens (id,user_id,name,token_hash,scopes,expires_at,mfa_verified) VALUES (:id,:user,:name,:hash,CAST(:scopes AS jsonb),now() + CAST(:ttl AS integer) * interval '1 second',CAST(:mfa AS boolean)) RETURNING created_at::text, expires_at::text");
            $stmt->execute([
                'id' => $issued['id'], 'user' => $principal['user']['id'], 'name' => $name,
                'hash' => $issued['hash'], 'scopes' => json_encode(array_values($scopes), JSON_THROW_ON_ERROR), 'ttl' => $expiresIn, 'mfa' => ($principal['mfa_verified'] ?? false) ? 'true' : 'false',
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) throw new RuntimeException('Could not issue API token.');
            $this->audit($pdo, $principal['user']['id'], 'auth.token.created', 'success', 'api_token', $issued['id']);
            return ['id' => $issued['id'], 'name' => $name, 'scopes' => $scopes, 'created_at' => $row['created_at'],
                'expires_at' => $row['expires_at'], 'token' => $issued['credential']];
        });
    }

    /** @param array<string,mixed> $principal @return list<array<string,mixed>> */
    public function tokens(array $principal): array
    {
        $stmt = $this->database->connection()->prepare("SELECT id::text, name, scopes::text, created_at::text, expires_at::text, last_used_at::text FROM api_tokens WHERE user_id = :user AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > now()) ORDER BY created_at DESC LIMIT 100");
        $stmt->execute(['user' => $principal['user']['id']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => $r['id'], 'name' => $r['name'], 'scopes' => json_decode((string) $r['scopes'], true),
            'created_at' => $r['created_at'], 'expires_at' => $r['expires_at'], 'last_used_at' => $r['last_used_at'],
        ], $rows);
    }

    /** @param array<string,mixed> $principal */
    public function revokeToken(array $principal, string $id): void
    {
        $this->onlySession($principal);
        $this->database->transaction(function (PDO $pdo) use ($principal, $id): void {
            $this->assertLiveSession($pdo, $principal);
            $stmt = $pdo->prepare('UPDATE api_tokens SET revoked_at = now() WHERE id = :id AND user_id = :user AND revoked_at IS NULL');
            $stmt->execute(['id' => $id, 'user' => $principal['user']['id']]);
            if ($stmt->rowCount() !== 1) throw new HttpException(404, 'API token not found.', 'not_found');
            $this->audit($pdo, $principal['user']['id'], 'auth.token.revoked', 'success', 'api_token', $id);
        });
    }

    /** @param array<string,mixed> $principal */
    private function onlySession(array $principal): void
    {
        if (($principal['mode'] ?? '') !== 'session') throw self::unauthorized();
    }

    /** @param array<string,mixed> $principal */
    private function assertLiveSession(PDO $pdo, array $principal): void
    {
        SessionService::assertLive($pdo, $principal);
    }

    /** @param array<string,mixed> $row @return array<string,string> */
    private function publicUser(array $row, string $idKey = 'id'): array
    {
        return SessionService::publicUser($row, $idKey);
    }

    private function appKey(): string
    {
        $key = EnvironmentLoader::getString('APP_KEY');
        if (str_starts_with($key, 'base64:')) $key = base64_decode(substr($key, 7), true) ?: '';
        if (strlen($key) < 32 || strlen(count_chars($key, 3)) < 8) throw new RuntimeException('Application encryption key is not configured securely.');
        return $key;
    }

    private static function dbBool(mixed $value): bool
    {
        return SessionService::dbBool($value);
    }

    private static function unauthorized(): HttpException
    {
        return SessionService::unauthorized();
    }

    private function audit(PDO $pdo, ?string $user, string $action, string $result, ?string $target = null, ?string $targetId = null, array $payload = []): void
    {
        $stmt = $pdo->prepare('INSERT INTO audit_log (actor_type, actor_id, action, target_type, target_id, result, payload) VALUES (:type,:user,:action,:target,:target_id,:result,CAST(:payload AS jsonb))');
        $stmt->execute(['type' => $user === null ? 'anonymous' : 'user', 'user' => $user,
            'action' => $action, 'target' => $target, 'target_id' => $targetId, 'result' => $result, 'payload' => json_encode($payload === [] ? (object)[] : $payload, JSON_THROW_ON_ERROR)]);
    }
}
