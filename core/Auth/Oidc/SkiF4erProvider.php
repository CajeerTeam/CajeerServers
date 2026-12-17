<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\VerifiedExternalIdentity;
use RuntimeException;

/** Live OpenID Connect discovery, PKCE authorization, token endpoint and RSA JWT validation. */
final class SkiF4erProvider
{
    private ?array $metadata = null;
    private ?array $keys = null;
    private readonly OidcHttp $http;

    public function __construct(public readonly SkiF4erConfig $config, ?OidcHttp $http = null)
    {
        $this->http = $http ?? new OidcHttp($config->issuer, $config->caFile);
    }

    private function metadata(): array
    {
        if ($this->metadata !== null) return $this->metadata;
        $endpoint = $this->config->issuer . '/.well-known/openid-configuration';
        $body = $this->http->request('GET', $endpoint);
        $data = OidcTokenVerifier::json($body);
        if (($data['issuer'] ?? null) !== $this->config->issuer) throw new RuntimeException('OIDC discovery issuer mismatch.');
        foreach (['authorization_endpoint','token_endpoint','jwks_uri'] as $name) {
            if (!is_string($data[$name] ?? null)) throw new RuntimeException('OIDC discovery missing ' . $name . '.');
            SkiF4erConfig::assertHttps($data[$name]);
            if (!SkiF4erConfig::sameOrigin($this->config->issuer, $data[$name])) {
                throw new RuntimeException('OIDC endpoint outside pinned issuer origin.');
            }
        }
        if (!in_array('code', $data['response_types_supported'] ?? [], true)
            || !in_array('RS256', $data['id_token_signing_alg_values_supported'] ?? [], true)) {
            throw new RuntimeException('OIDC provider must support code flow and RS256.');
        }
        if (isset($data['code_challenge_methods_supported']) && !in_array('S256', $data['code_challenge_methods_supported'], true)) {
            throw new RuntimeException('OIDC provider does not support PKCE S256.');
        }
        if (isset($data['token_endpoint_auth_methods_supported']) && !in_array('client_secret_basic', $data['token_endpoint_auth_methods_supported'], true)) {
            throw new RuntimeException('OIDC provider must support client_secret_basic.');
        }
        return $this->metadata = $data;
    }

    private function keys(bool $reload = false): array
    {
        if (!$reload && $this->keys !== null) return $this->keys;
        $response = OidcTokenVerifier::json($this->http->request('GET', $this->metadata()['jwks_uri']));
        if (!is_array($response['keys'] ?? null) || count($response['keys']) < 1 || count($response['keys']) > 50) {
            throw new RuntimeException('OIDC JWKS has no valid keys.');
        }
        OidcTokenVerifier::validateJwks($response);
        return $this->keys = $response;
    }

    /** Performs real TLS discovery and JWKS retrieval; safe to run from CLI without a database. */
    public function probe(): array
    {
        $metadata = $this->metadata();
        $keys = $this->keys();
        return ['issuer'=>$metadata['issuer'], 'authorization_endpoint'=>$metadata['authorization_endpoint'],
            'token_endpoint'=>$metadata['token_endpoint'], 'jwks_keys'=>count($keys['keys']),
            'code_flow'=>true, 'pkce'=>'S256', 'id_token_algorithm'=>'RS256',
            'backchannel_logout_supported'=>($metadata['backchannel_logout_supported']??false)===true,
            'rp_initiated_logout_supported'=>isset($metadata['end_session_endpoint'])];
    }

    /** Reject unadvertised logout capabilities; never follow an arbitrary logout URL. */
    public function endSessionUrl(): ?string
    {
        if ($this->config->postLogoutRedirectUri==='') return null;
        $data=$this->metadata();
        $url=$data['end_session_endpoint']??null;
        if (!is_string($url)) return null;
        SkiF4erConfig::assertHttps($url);
        if (!SkiF4erConfig::sameOrigin($url,$this->config->issuer))
            throw new RuntimeException('Unsafe OIDC end-session endpoint.');
        return $url . '?' . http_build_query(['client_id'=>$this->config->clientId,
            'post_logout_redirect_uri'=>$this->config->postLogoutRedirectUri], '', '&', PHP_QUERY_RFC3986);
    }

    /** Verified back-channel logout event, no HTTP bearer tokens or frontend claims trusted. */
    public function verifyBackchannelLogout(string $jwt): array
    {
        if (($this->metadata()['backchannel_logout_supported']??false)!==true)
            throw new RuntimeException('OIDC provider does not advertise back-channel logout.');
        $verify=new OidcTokenVerifier();
        try {
            return $verify->verifyLogoutToken($jwt,$this->keys(),$this->config->issuer,$this->config->clientId);
        } catch (RuntimeException) {
            return $verify->verifyLogoutToken($jwt,$this->keys(true),$this->config->issuer,$this->config->clientId);
        }
    }

    public function authorizationUrl(string $state, string $nonce, string $challenge): string
    {
        foreach ([$state,$nonce,$challenge] as $v) {
            if (!preg_match('/^[A-Za-z0-9_-]{40,128}$/D', $v)) throw new RuntimeException('Invalid OIDC transaction parameter.');
        }
        $url = $this->metadata()['authorization_endpoint'];
        return $url . '?' . http_build_query([
            'response_type'=>'code', 'client_id'=>$this->config->clientId,
            'redirect_uri'=>$this->config->redirectUri, 'scope'=>'openid email profile',
            'state'=>$state, 'nonce'=>$nonce, 'code_challenge'=>$challenge,
            'code_challenge_method'=>'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Exchange a real one-use authorization code; return only a verified identity proof. */
    public function exchange(string $code, string $verifier, string $nonce): VerifiedExternalIdentity
    {
        if ($code === '' || strlen($code) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $code)
            || !preg_match('/^[A-Za-z0-9_-]{43,128}$/D', $verifier)) {
            throw new RuntimeException('Invalid OIDC authorization code or PKCE verifier.');
        }
        $secret = base64_encode(rawurlencode($this->config->clientId) . ':' . rawurlencode($this->config->clientSecret));
        $raw = $this->http->request('POST', $this->metadata()['token_endpoint'], [
            'grant_type'=>'authorization_code', 'code'=>$code, 'redirect_uri'=>$this->config->redirectUri,
            'code_verifier'=>$verifier,
        ], $secret);
        $response = OidcTokenVerifier::json($raw);
        $idToken = $response['id_token'] ?? null;
        $accessToken = $response['access_token'] ?? null;
        if (!is_string($idToken) || !is_string($accessToken) || $accessToken === ''
            || !is_string($response['token_type'] ?? null) || strcasecmp($response['token_type'], 'Bearer') !== 0) {
            throw new RuntimeException('Incomplete OIDC token response.');
        }
        $verifierService = new OidcTokenVerifier();
        try {
            return $verifierService->verify($idToken, $this->keys(), $this->config->issuer, $this->config->clientId, $nonce, $accessToken);
        } catch (RuntimeException) {
            // Exactly one fresh JWKS retrieval handles a legitimate signing-key rotation.
            return $verifierService->verify($idToken, $this->keys(true), $this->config->issuer, $this->config->clientId, $nonce, $accessToken);
        }
    }
}
