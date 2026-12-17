<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Security\SecretBox;
use Cajeer\Servers\Security\RateLimiter;
use Cajeer\Servers\Http\Exception\HttpException;
use PDO;
use RuntimeException;

/** Server-side, browser-bound, single-consumption OAuth state, backed by PostgreSQL. */
final class SkiF4erFlow
{
    public const STATE_TTL = 300;
    public const COOKIE = '__Host-cajeer_oidc';

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly AuthenticationService $auth,
        private readonly SecretBox $secretBox,
        private readonly SkiF4erProvider $provider,
        private readonly RateLimiter $limiter,
    ) {}

    /** @return array{authorization_url:string,state_cookie:string,expires_in:int} */
    public function begin(string $clientAddress = 'unknown', string $purpose = 'login'): array
    {
        $this->auth->assertInstalled();
        if (!in_array($purpose, ['login','link'], true)) throw new \InvalidArgumentException('Invalid OIDC transaction purpose.');
        if (strlen($clientAddress) > 128 || $clientAddress === '') $clientAddress = 'unknown';
        // A failed/busy request consumes a durable IP budget; the browser is never issued a state.
        $allowed = $this->database->transaction(fn(PDO $pdo): bool =>
            $this->limiter->hit($pdo, 'auth.oidc.begin.'.$purpose, $clientAddress, 20, 900));
        if (!$allowed) throw new HttpException(429,'Too many external login requests.','rate_limited',['Retry-After'=>'900']);
        $state = OidcTokenVerifier::b64(random_bytes(32));
        $browser = OidcTokenVerifier::b64(random_bytes(32));
        $nonce = OidcTokenVerifier::b64(random_bytes(32));
        $verifier = OidcTokenVerifier::b64(random_bytes(32));
        $challenge = OidcTokenVerifier::b64(hash('sha256', $verifier, true));
        // Fail before creating any DB transaction if Discovery is unavailable.
        $url = $this->provider->authorizationUrl($state, $nonce, $challenge);
        $cipher = $this->secretBox->seal(json_encode(['nonce'=>$nonce,'verifier'=>$verifier], JSON_THROW_ON_ERROR), 'oidc:' . $state);
        $this->database->transaction(function (PDO $pdo) use ($state,$browser,$cipher): void {
            $pdo->prepare('DELETE FROM auth_oidc_transactions WHERE expires_at < clock_timestamp()')->execute();
            $query = $pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_transactions(state_digest,browser_digest,issuer,sealed_payload,expires_at)
VALUES (:state,:browser,:issuer,:sealed,clock_timestamp() + interval '5 minutes')
SQL);
            $query->execute(['state'=>hash('sha256',$state),'browser'=>hash('sha256',$browser),
                'issuer'=>$this->provider->config->issuer,'sealed'=>base64_encode($cipher)]);
        });
        return ['authorization_url'=>$url,'state_cookie'=>self::COOKIE.'='.$browser.'; Path=/; HttpOnly; Secure; SameSite=Lax; Max-Age=300',
            'expires_in'=>self::STATE_TTL, 'state_digest'=>hash('sha256', $state)];
    }

    /** Browser cookie is taken from the callback Cookie header, NEVER from query/body. */
    public function complete(string $state, string $code, string $browserCookie): VerifiedExternalIdentity
    {
        $this->auth->assertInstalled();
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $state) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $browserCookie)) {
            throw new RuntimeException('Invalid OIDC browser state.');
        }
        // DELETE RETURNING is atomic. Every callback, including failed token exchange,
        // consumes the state exactly once. No tokens or code ever enter PostgreSQL.
        $payload = $this->database->transaction(function (PDO $pdo) use ($state,$browserCookie): string {
            $query = $pdo->prepare(<<<'SQL'
DELETE FROM auth_oidc_transactions
WHERE state_digest=:state AND browser_digest=:browser AND issuer=:issuer
  AND expires_at > clock_timestamp()
RETURNING sealed_payload
SQL);
            $query->execute(['state'=>hash('sha256',$state),'browser'=>hash('sha256',$browserCookie),
                'issuer'=>$this->provider->config->issuer]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !is_string($row['sealed_payload'] ?? null)) {
                throw new RuntimeException('OIDC transaction expired, reused, or browser binding invalid.');
            }
            return $row['sealed_payload'];
        });
        $sealed = base64_decode($payload, true);
        if (!is_string($sealed)) throw new RuntimeException('Corrupt OIDC transaction.');
        $context = OidcTokenVerifier::json($this->secretBox->open($sealed,'oidc:' . $state));
        if (!is_string($context['nonce'] ?? null) || !is_string($context['verifier'] ?? null)) {
            throw new RuntimeException('Corrupt OIDC transaction context.');
        }
        return $this->provider->exchange($code, $context['verifier'], $context['nonce']);
    }

    /** Trusted server integrations only; the browser callback uses SkiF4erLoginService
     * to preserve a separate MFA confirmation step before issuing a local session.
     */
    public function completeAndLogin(string $state, string $code, string $browserCookie, string $ip, ?string $mfa): array
    {
        $proof = $this->complete($state, $code, $browserCookie);
        return $this->auth->loginVerifiedExternal($proof, $ip, $mfa);
    }

    public static function cookieFromHeader(string $header): ?string
    {
        if (strlen($header) > 8192) return null;
        $found = null;
        foreach (explode(';',$header) as $part) {
            $parts = explode('=',trim($part),2);
            if (count($parts) !== 2 || $parts[0] !== self::COOKIE) continue;
            if ($found !== null || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $parts[1])) return null;
            $found = $parts[1];
        }
        return $found;
    }

    public static function clearCookie(): string
    {
        return self::COOKIE.'=; Path=/; HttpOnly; Secure; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
    }
}
