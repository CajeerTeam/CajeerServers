<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Security\RateLimiter;
use Cajeer\Servers\Database\DatabaseManager;
use PDO;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Runtime\HttpResponse;
use Throwable;

/** Browser redirects and a same-origin JSON MFA completion; no OAuth credentials enter URLs. */
final class SkiF4erLoginController
{
    public function __construct(
        private readonly AuthenticationService $auth,
        private readonly SkiF4erFlow $flow,
        private readonly SkiF4erLoginService $login,
        private readonly SkiF4erAccounts $accounts,
        private readonly IdentityPolicy $identityPolicy,
        private readonly DatabaseManager $database,
        private readonly RateLimiter $limiter,
    ) {}

    /** Safe to call without building a disabled provider in the DI container. */
    public static function status(): HttpResponse
    {
        return HttpResponse::json(['enabled'=>EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false')==='true',
            'registration_enabled'=>SkiF4erAccounts::registrationEnabled()]);
    }

    public function start(HttpRequest $request): HttpResponse
    {
        $this->auth->requireSameOrigin($request);
        try {
            if (!$this->identityPolicy->allows('login')) return self::redirect('/login?skif4er=unavailable');
            $begin=$this->flow->begin(self::clientAddress());
        } catch (Throwable $e) {
            error_log('SkiF4er login initiation failed: '.$e::class);
            return self::redirect('/login?skif4er=unavailable');
        }
        return self::redirect($begin['authorization_url'])->withCookie($begin['state_cookie']);
    }

    public function callback(HttpRequest $request): HttpResponse
    {
        // The IdP navigates here using GET (authorization response mode=query).
        $header=$request->header('Cookie','');
        $browser=SkiF4erFlow::cookieFromHeader($header);
        $state=$request->query['state']??null;
        $code=$request->query['code']??null;
        // Limit unauthenticated callbacks before any state lookup or token exchange.
        try {
            $ip=self::clientAddress();
            $allowed=$this->database->transaction(fn(PDO $pdo): bool =>
                $this->limiter->hit($pdo,'auth.oidc.callback',$ip,60,900));
        } catch (Throwable $e) {
            error_log('OIDC callback admission failed: '.$e::class);
            $allowed=false;
        }
        if (!$allowed) return self::redirect('/login?skif4er=unavailable')
            ->withCookie(SkiF4erFlow::clearCookie())->withCookie(SkiF4erLoginService::clearCookie())
            ->withCookie(SkiF4erAccounts::clearLinkCookie());
        $isLink=is_string($state) && $this->accounts->isLinkState($state);
        $base=self::redirect($isLink?'/settings?skif4er=link_failed':'/login?skif4er=failed')
            ->withCookie(SkiF4erFlow::clearCookie())->withCookie(SkiF4erLoginService::clearCookie())
            ->withCookie(SkiF4erAccounts::clearLinkCookie());
        if (!is_string($browser) || !is_string($state) || !is_string($code)
            || isset($request->query['error']) || strlen($code)>2048) return $base;
        try {
            // Exactly one callback consumes the signed OIDC state. Link requests can
            // never be accepted as ordinary logins if their link cookie is missing.
            if ($isLink && SkiF4erAccounts::linkCookieFromHeader($header)===null) return $base;
            if (!$this->identityPolicy->allows($isLink?'link':'login')) return $base;
            $proof=$this->flow->complete($state,$code,$browser);
            if ($isLink) {
                $this->accounts->completeLink($state,SkiF4erAccounts::linkCookieFromHeader($header),$proof);
                return self::redirect('/settings?skif4er=linked')
                    ->withCookie(SkiF4erFlow::clearCookie())
                    ->withCookie(SkiF4erAccounts::clearLinkCookie())
                    ->withCookie(SkiF4erLoginService::clearCookie());
            }
            // Provision only when explicitly enabled and the signed ID token asserts
            // a verified email with no pre-existing local user. No email account merge.
            $registered=$this->accounts->registerIfEligible($proof,self::clientAddress());
            $accepted=$this->login->accept($proof,self::clientAddress());
            if ($accepted['kind']==='mfa_required') {
                return self::redirect('/login?skif4er=mfa')->withCookie(SkiF4erAccounts::clearLinkCookie())->withCookie(SkiF4erFlow::clearCookie())
                    ->withCookie($accepted['cookie']);
            }
            return self::redirect($registered?'/settings':'/')->withCookie(SkiF4erAccounts::clearLinkCookie())->withCookie(SkiF4erFlow::clearCookie())
                ->withCookie(SkiF4erLoginService::clearCookie())->withCookie($accepted['login']['cookie']);
        } catch (Throwable $e) {
            // Avoid exposing identity existence, token details, internal errors or provider data.
            error_log('SkiF4er login callback rejected: '.$e::class);
            return $base;
        }
    }

    public function finish(HttpRequest $request): HttpResponse
    {
        $this->auth->requireSameOrigin($request);
        $ticket=SkiF4erLoginService::ticketFromHeader($request->header('Cookie',''));
        if (!is_string($ticket)) {
            throw new HttpException(401,'External login confirmation invalid.','external_login_invalid');
        }
        $input=$request->attribute('json');
        $login=$this->login->finish($ticket,(string)$input['mfa_code'],self::clientAddress());
        return HttpResponse::json(['user'=>$login['user'],'csrf_token'=>$login['csrf_token'],
            'expires_in'=>$login['expires_in'],'auth_type'=>'session'])
            ->withCookie(SkiF4erLoginService::clearCookie())->withCookie($login['cookie']);
    }

    public function cancel(HttpRequest $request): HttpResponse
    {
        $this->auth->requireSameOrigin($request);
        $this->login->cancel(SkiF4erLoginService::ticketFromHeader($request->header('Cookie','')));
        return (new HttpResponse(204,''))->withCookie(SkiF4erLoginService::clearCookie())
            ->withCookie(SkiF4erFlow::clearCookie());
    }

    private static function clientAddress(): string
    {
        return (string)($_SERVER['REMOTE_ADDR']??'unknown');
    }

    private static function redirect(string $target): HttpResponse
    {
        return new HttpResponse(303,'',['Location'=>$target,'Cache-Control'=>'no-store']);
    }
}
