<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Security\SecretBox;
use PDO;
use RuntimeException;

/** Complete a verified browser OIDC login, including mandatory local MFA.
 * No externally asserted email, role, or MFA level is trusted.
 */
final class SkiF4erLoginService
{
    public const MFA_COOKIE = '__Host-cajeer_oidc_mfa';
    private const MAX_MFA_ATTEMPTS = 5;

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly AuthenticationService $auth,
        private readonly SecretBox $secretBox,
    ) {}

    /** @return array{kind:string,cookie?:string,login?:array<string,mixed>} */
    public function accept(VerifiedExternalIdentity $proof, string $address): array
    {
        $requiresMfa = $this->auth->externalRequiresMfa($proof);
        if (!$requiresMfa) {
            return ['kind'=>'signed_in', 'login'=>$this->auth->loginVerifiedExternal($proof, $address)];
        }
        // Only a signed, nonce-bound, linked provider identity reaches this point.
        // A pending login is not an authenticated user session.
        $ticket = OidcTokenVerifier::b64(random_bytes(32));
        $context = json_encode([
            'issuer'=>$proof->issuer, 'subject'=>$proof->subject, 'digest'=>$proof->assertionDigest,
            'issued'=>$proof->issuedAt, 'expires'=>$proof->expiresAt,
            'email'=>$proof->verifiedEmail, 'name'=>$proof->displayName, 'sid'=>$proof->providerSessionId,
        ], JSON_THROW_ON_ERROR);
        $sealed = base64_encode($this->secretBox->seal($context, 'oidc-mfa:' . $ticket));
        $ttl = min(180, $proof->exchangeExpiresAt() - time());
        if ($ttl <= 0) throw new HttpException(401, 'External login expired.', 'external_login_expired');
        $this->database->transaction(function (PDO $pdo) use ($ticket,$sealed,$ttl): void {
            $pdo->prepare('DELETE FROM auth_oidc_pending_mfa WHERE expires_at < clock_timestamp()')->execute();
            $stmt=$pdo->prepare(<<<'SQL'
INSERT INTO auth_oidc_pending_mfa(ticket_digest,sealed_identity,expires_at)
VALUES (:digest,:sealed,clock_timestamp() + CAST(:seconds AS integer) * interval '1 second')
SQL);
            $stmt->execute(['digest'=>hash('sha256',$ticket),'sealed'=>$sealed,'seconds'=>$ttl]);
        });
        return ['kind'=>'mfa_required','cookie'=>self::cookie($ticket, $ttl)];
    }

    /** A single pending ticket is bound to an HttpOnly Secure cookie, never a request body value.
     * Wrong MFA attempts are serialized and rate-limited without exhausting the verified proof.
     * @return array{user:array<string,string>,cookie:string,csrf_token:string,expires_in:int}
     */
    public function finish(string $ticket, string $mfa, string $address): array
    {
        if (!self::validTicket($ticket) || strlen($mfa) < 6 || strlen($mfa) > 64) {
            throw new HttpException(401, 'External login confirmation invalid.', 'external_login_invalid');
        }
        $result = $this->database->transaction(function (PDO $pdo) use ($ticket,$mfa,$address): array {
            $stmt=$pdo->prepare(<<<'SQL'
SELECT sealed_identity,attempts FROM auth_oidc_pending_mfa
WHERE ticket_digest=:digest AND expires_at>clock_timestamp() AND attempts<:limit FOR UPDATE
SQL);
            $stmt->execute(['digest'=>hash('sha256',$ticket),'limit'=>self::MAX_MFA_ATTEMPTS]);
            $row=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) return ['error'=>true];
            $sealed=base64_decode((string) $row['sealed_identity'], true);
            if (!is_string($sealed)) throw new RuntimeException('Corrupt external login proof.');
            $context=OidcTokenVerifier::json($this->secretBox->open($sealed,'oidc-mfa:' . $ticket));
            $proof=new VerifiedExternalIdentity(
                (string)($context['issuer']??''),(string)($context['subject']??''),
                (string)($context['digest']??''),(int)($context['issued']??0),(int)($context['expires']??0),
                is_string($context['email']??null)?$context['email']:null, is_string($context['name']??null)?$context['name']:null,
                is_string($context['sid']??null)?$context['sid']:null,
            );
            if (!$proof->isFresh(time())) {
                $pdo->prepare('DELETE FROM auth_oidc_pending_mfa WHERE ticket_digest=:digest')
                    ->execute(['digest'=>hash('sha256',$ticket)]);
                return ['error'=>true];
            }
            try {
                $login=$this->auth->loginVerifiedExternal($proof, $address, $mfa, true);
            } catch (HttpException $error) {
                // The caller's local MFA failures remain audited by AuthenticationService.
                // The externally authenticated proof is never returned to the browser.
                $pdo->prepare('UPDATE auth_oidc_pending_mfa SET attempts=attempts+1 WHERE ticket_digest=:digest')
                    ->execute(['digest'=>hash('sha256',$ticket)]);
                return ['error'=>true,'status'=>$error->status];
            }
            $pdo->prepare('DELETE FROM auth_oidc_pending_mfa WHERE ticket_digest=:digest')
                ->execute(['digest'=>hash('sha256',$ticket)]);
            return $login;
        });
        if (($result['error']??false) === true) {
            $status=(int)($result['status']??401);
            throw new HttpException($status===429?429:401, 'External login confirmation invalid.', 'external_login_invalid');
        }
        return $result;
    }

    public function cancel(?string $ticket): void
    {
        if (!is_string($ticket) || !self::validTicket($ticket)) return;
        $this->database->connection()->prepare('DELETE FROM auth_oidc_pending_mfa WHERE ticket_digest=:digest')
            ->execute(['digest'=>hash('sha256',$ticket)]);
    }

    public static function cookie(string $ticket, int $ttl): string
    {
        if (!self::validTicket($ticket) || $ttl < 1 || $ttl > 180) throw new \InvalidArgumentException('Invalid MFA ticket.');
        return self::MFA_COOKIE.'='.$ticket.'; Path=/; HttpOnly; Secure; SameSite=Strict; Max-Age='.$ttl;
    }

    public static function clearCookie(): string
    {
        return self::MFA_COOKIE.'=; Path=/; HttpOnly; Secure; SameSite=Strict; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
    }

    public static function ticketFromHeader(string $header): ?string
    {
        if (strlen($header)>8192) return null;
        $found=null;
        foreach (explode(';',$header) as $pair) {
            $parts=explode('=',trim($pair),2);
            if (count($parts)!==2 || $parts[0]!==self::MFA_COOKIE) continue;
            if ($found!==null || !self::validTicket($parts[1])) return null;
            $found=$parts[1];
        }
        return $found;
    }

    private static function validTicket(string $ticket): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/D',$ticket)===1;
    }
}
