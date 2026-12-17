<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Runtime\HttpResponse;
use Throwable;

/** Live RP logout and OIDC Back-Channel Logout. A signed event can only revoke local sessions. */
final class SkiF4erSessionController
{
    public function __construct(
        private readonly AuthenticationService $auth,
        private readonly SkiF4erSessionRevocation $revocation,
        private readonly SkiF4erProvider $provider,
    ) {}

    /** Local logout always succeeds independently of IdP availability; the browser can
     * optionally continue to the issuer's advertised end_session_endpoint.
     */
    public function logout(HttpRequest $request): HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        $this->auth->requireCsrf($request,$principal);
        $wasExternal=($principal['auth_method']??null)==='external';
        $this->auth->logout($principal);
        $redirect=null;
        if ($wasExternal) {
            try { $redirect=$this->provider->endSessionUrl(); }
            catch (Throwable $e) { error_log('External RP logout unavailable: '.$e::class); }
        }
        return HttpResponse::json(['logout_url'=>$redirect])->withCookie($this->auth->cookie()->clear());
    }

    /** Provider-to-RP logout: only POSTed, pinned issuer-signed logout_token is accepted.
     * Never uses application session cookies, API tokens, Origin, or untrusted IdP URLs.
     * Subject-only events revoke all sessions for that binding; sid events are precise.
     */
    public function backchannel(HttpRequest $request): HttpResponse
    {
        $this->auth->assertInstalled();
        if ($request->bodyTruncated || strlen($request->body)>32768) throw self::invalid();
        $type=strtolower(trim(explode(';',$request->header('Content-Type',''),2)[0]));
        if ($type!=='application/x-www-form-urlencoded'
            || preg_match('/\Alogout_token=([A-Za-z0-9._-]{10,32760})\z/D',$request->body,$match)!==1) {
            throw self::invalid();
        }
        try { $event=$this->provider->verifyBackchannelLogout($match[1]); }
        catch (Throwable $e) {
            // Deliberately do not log the token, subject, or raw provider response.
            error_log('OIDC back-channel logout rejected: '.$e::class);
            throw self::invalid();
        }
        $this->revocation->revokeVerified($event);
        return new HttpResponse(200,'',['Cache-Control'=>'no-store']);
    }

    private static function invalid():HttpException
    { return new HttpException(400,'Invalid back-channel logout request.','invalid_logout_token'); }
}
