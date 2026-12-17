<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use RuntimeException;

/** RSA SHA-256 ID-token signature verification using PHP OpenSSL, no JWT library or alg fallback. */
final class OidcTokenVerifier
{
    public static function decode(string $part): string
    {
        if ($part === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $part) !== 1 || strlen($part) % 4 === 1) throw new RuntimeException('Invalid OIDC base64url.');
        $decoded = base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4), true);
        if (!is_string($decoded) || rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') !== $part) throw new RuntimeException('Noncanonical OIDC base64url.');
        return $decoded;
    }

    public static function json(string $raw): array
    {
        try { $value = json_decode($raw, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (\JsonException) { throw new RuntimeException('Invalid OIDC JSON.'); }
        if (!is_array($value) || array_is_list($value)) throw new RuntimeException('Expected an OIDC JSON object.');
        return $value;
    }

    private static function asn1(string $tag, string $data): string
    {
        $n = strlen($data);
        if ($n < 128) return $tag . chr($n) . $data;
        $length = '';
        while ($n > 0) { $length = chr($n & 255) . $length; $n >>= 8; }
        return $tag . chr(0x80 | strlen($length)) . $length . $data;
    }

    private static function integer(string $value): string
    {
        $value = ltrim($value, "\0");
        if ($value === '') throw new RuntimeException('Empty RSA integer.');
        return self::asn1("\x02", ((ord($value[0]) & 0x80) !== 0 ? "\0" : '') . $value);
    }

    private static function pem(array $jwk): string
    {
        if (($jwk['kty'] ?? null) !== 'RSA' || (isset($jwk['use']) && $jwk['use'] !== 'sig')
            || (isset($jwk['alg']) && $jwk['alg'] !== 'RS256') || isset($jwk['d'])
            || (isset($jwk['key_ops']) && (!is_array($jwk['key_ops']) || !in_array('verify', $jwk['key_ops'], true)))
            || !is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
            throw new RuntimeException('Unsupported OIDC JWK.');
        }
        $n = self::decode($jwk['n']); $e = self::decode($jwk['e']);
        if (strlen($n) < 256 || strlen($n) > 1024 || strlen($e) < 1 || strlen($e) > 4) throw new RuntimeException('Insecure RSA key.');
        $rsa = self::asn1("\x30", self::integer($n) . self::integer($e));
        $spki = self::asn1("\x30", self::asn1("\x30", "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00") . self::asn1("\x03", "\x00" . $rsa));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki),64,"\n") . "-----END PUBLIC KEY-----\n";
    }

    /** Validate the remote JWKS during health checks, not just its JSON shape. */
    public static function validateJwks(array $jwks): int
    {
        $keys = $jwks['keys'] ?? null;
        if (!is_array($keys) || $keys === [] || count($keys) > 50) throw new RuntimeException('Invalid OIDC JWKS.');
        $seen = []; $usable = 0;
        foreach ($keys as $key) {
            if (!is_array($key) || !is_string($key['kid'] ?? null) || $key['kid'] === '' || strlen($key['kid']) > 256) {
                throw new RuntimeException('Malformed OIDC JWK.');
            }
            if (isset($seen[$key['kid']])) throw new RuntimeException('Duplicate OIDC JWK kid.');
            $seen[$key['kid']] = true;
            if (($key['kty'] ?? null) !== 'RSA') continue;
            $pub = openssl_pkey_get_public(self::pem($key));
            if ($pub === false) throw new RuntimeException('Invalid OIDC RSA JWK.');
            $usable++;
        }
        if ($usable < 1) throw new RuntimeException('No supported OIDC RS256 signing key.');
        return $usable;
    }

    public function verify(string $jwt, array $jwks, string $issuer, string $audience, string $nonce, ?string $accessToken = null): VerifiedExternalIdentity
    {
        if (strlen($jwt) > 32768 || substr_count($jwt, '.') !== 2) throw new RuntimeException('Invalid OIDC ID token.');
        [$h,$p,$s] = explode('.', $jwt);
        $header = self::json(self::decode($h));
        $claims = self::json(self::decode($p));
        if (($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null) || ($header['kid'] ?? '') === '' || strlen($header['kid']) > 256
            || (isset($header['typ']) && !in_array($header['typ'], ['JWT','jwt'], true)) || isset($header['crit'])
            || isset($header['jwk']) || isset($header['jku']) || isset($header['x5u'])) {
            throw new RuntimeException('Unsupported ID-token header.');
        }
        $keys = $jwks['keys'] ?? null;
        if (!is_array($keys) || count($keys) > 50) throw new RuntimeException('Invalid OIDC JWKS.');
        $matches = array_values(array_filter($keys, static fn ($key): bool => is_array($key) && ($key['kid'] ?? null) === $header['kid']));
        if (count($matches) !== 1) throw new RuntimeException('Unknown or duplicate OIDC signing key.');
        $public = openssl_pkey_get_public(self::pem($matches[0]));
        if ($public === false) throw new RuntimeException('Invalid OIDC signing key.');
        $sig = self::decode($s);
        if (openssl_verify($h . '.' . $p, $sig, $public, OPENSSL_ALGO_SHA256) !== 1) throw new RuntimeException('OIDC ID token signature invalid.');
        $now = time();
        $aud = $claims['aud'] ?? null;
        $audiences = is_string($aud) ? [$aud] : $aud;
        if (!is_array($audiences) || $audiences === [] || count($audiences) > 10 || !in_array($audience, $audiences, true)
            || (count($audiences) > 1 && ($claims['azp'] ?? null) !== $audience)
            || (isset($claims['azp']) && $claims['azp'] !== $audience)
            || ($claims['iss'] ?? null) !== $issuer || !is_string($claims['sub'] ?? null)
            || ($claims['sub'] ?? '') === '' || strlen($claims['sub']) > 255
            || !is_int($claims['exp'] ?? null) || !is_int($claims['iat'] ?? null)
            || $claims['exp'] <= $now || $claims['iat'] > $now + 30 || $claims['iat'] < $now - 3600
            || $claims['exp'] <= $claims['iat'] || $claims['exp'] > $claims['iat'] + 86400
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 30))
            || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])) {
            throw new RuntimeException('OIDC token claims are not valid for this transaction.');
        }
        if (isset($claims['at_hash'])) {
            if ($accessToken === null || !is_string($claims['at_hash'])
                || !hash_equals(self::b64(substr(hash('sha256', $accessToken, true), 0, 16)), $claims['at_hash'])) {
                throw new RuntimeException('OIDC access-token hash mismatch.');
            }
        }
        // Only a cryptographically signed, explicitly email_verified=true OIDC claim may
        // bootstrap a new local account. Neither email nor roles resolve existing users.
        $email = null;
        if (($claims['email_verified'] ?? null) === true && is_string($claims['email'] ?? null)) {
            $candidate = strtolower(trim($claims['email']));
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL) && strlen($candidate) <= 255) $email = $candidate;
        }
        $name = null;
        if (is_string($claims['name'] ?? null) && strlen($claims['name']) <= 255
            && ($candidate = trim($claims['name'])) !== '' && !preg_match('/[\x00-\x1f\x7f]/', $candidate)) {
            $name = $candidate;
        }
        if (isset($claims['sid']) && (!is_string($claims['sid']) || $claims['sid'] === '' || strlen($claims['sid']) > 255
            || preg_match('/[\x00-\x1f\x7f]/', $claims['sid']))) {
            throw new RuntimeException('Invalid OIDC provider session identifier.');
        }
        return new VerifiedExternalIdentity($issuer, $claims['sub'], hash('sha256', $jwt), $claims['iat'], $claims['exp'], $email, $name, $claims['sid'] ?? null);
    }

    /** OpenID Connect Back-Channel Logout 1.0: signature and OIDC logout claims.
     * A logout token must NOT be accepted as an ID token, or vice versa.
     * @return array{issuer:string,subject:?string,sid:?string,jti_hash:string,expires:int,issued_at:int}
     */
    public function verifyLogoutToken(string $jwt, array $jwks, string $issuer, string $audience): array
    {
        if (strlen($jwt) > 32768 || substr_count($jwt, '.') !== 2) throw new RuntimeException('Invalid logout token.');
        [$h,$p,$s]=explode('.', $jwt);
        $header=self::json(self::decode($h));
        $claims=self::json(self::decode($p));
        if (($header['alg']??null)!=='RS256' || !is_string($header['kid']??null) || $header['kid']==='' || strlen($header['kid'])>256
            || (isset($header['typ']) && !in_array($header['typ'],['JWT','jwt','logout+jwt'],true))
            || isset($header['crit']) || isset($header['jwk']) || isset($header['jku']) || isset($header['x5u'])) {
            throw new RuntimeException('Invalid back-channel JWT header.');
        }
        $keys=$jwks['keys']??null;
        if (!is_array($keys) || count($keys)>50) throw new RuntimeException('Invalid JWKS.');
        $matches=array_values(array_filter($keys,static fn($k):bool=>is_array($k)&&($k['kid']??null)===$header['kid']));
        if (count($matches)!==1) throw new RuntimeException('Unknown signing key.');
        $public=openssl_pkey_get_public(self::pem($matches[0]));
        if ($public===false || openssl_verify($h.'.'.$p,self::decode($s),$public,OPENSSL_ALGO_SHA256)!==1)
            throw new RuntimeException('Invalid back-channel JWT signature.');
        $now=time(); $aud=$claims['aud']??null; $audiences=is_string($aud)?[$aud]:$aud;
        $event='http://schemas.openid.net/event/backchannel-logout';
        $events=$claims['events']??null;
        // RFC 8417 OIDC event value must be an empty JSON object, not an array.
        try { $typed=json_decode(self::decode($p),false,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Invalid back-channel events.'); }
        $typedEvents=$typed->events??null;
        $eventValue=$typedEvents instanceof \stdClass ? ($typedEvents->{$event}??null) : null;
        $subject=$claims['sub']??null; $sid=$claims['sid']??null;
        if (($claims['iss']??null)!==$issuer || !is_array($audiences) || $audiences===[] || count($audiences)>10
            || !in_array($audience,$audiences,true)
            || (count($audiences)>1 && ($claims['azp']??null)!==$audience)
            || (isset($claims['azp']) && $claims['azp']!==$audience)
            || !is_int($claims['iat']??null) || $claims['iat']<$now-300 || $claims['iat']>$now+30
            || (isset($claims['exp']) && (!is_int($claims['exp']) || $claims['exp']<=$now || $claims['exp']>$claims['iat']+3600))
            || !is_string($claims['jti']??null) || $claims['jti']==='' || strlen($claims['jti'])>255
            || !is_array($events) || count($events)!==1 || !array_key_exists($event,$events) || $events[$event]!==[]
            || !($eventValue instanceof \stdClass) || get_object_vars($eventValue)!==[]
            || array_key_exists('nonce',$claims)
            || ($subject===null && $sid===null)
            || ($subject!==null && (!is_string($subject) || $subject==='' || strlen($subject)>255 || preg_match('/[\x00-\x1f\x7f]/',$subject)))
            || ($sid!==null && (!is_string($sid) || $sid==='' || strlen($sid)>255 || preg_match('/[\x00-\x1f\x7f]/',$sid)))) {
            throw new RuntimeException('Invalid back-channel logout claims.');
        }
        return ['issuer'=>$issuer,'subject'=>$subject,'sid'=>$sid,
            'jti_hash'=>hash('sha256',$claims['jti']),'expires'=>$now+600,'issued_at'=>$claims['iat']];
    }

    public static function b64(string $bytes): string { return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='); }
}
