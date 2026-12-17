<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Kernel\ServiceContainer;
use Cajeer\Servers\Http\Exception\HttpException;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Runtime\HttpResponse;

/** Account linking is an authenticated CSRF-protected *POST* + signed OIDC roundtrip. */
final class SkiF4erAccountController
{
    public function __construct(
        private readonly AuthenticationService $auth,
        private readonly SkiF4erAccounts $accounts,
        private readonly ServiceContainer $container,
    ) {}

    public function identities(HttpRequest $request): HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        return HttpResponse::json(['data'=>$this->accounts->list($principal),
            'registration_enabled'=>$this->container->get(IdentityPolicy::class)->allows('register')]);
    }

    public function beginLink(HttpRequest $request): HttpResponse
    {
        if (EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false')!=='true')
            throw new HttpException(404,'Not Found','not_found');
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        $this->auth->requireCsrf($request,$principal);
        $input=$request->attribute('json');
        $link=$this->accounts->beginLink($principal,$this->container->get(SkiF4erFlow::class),$input['password'],$input['mfa_code']??null);
        // JS navigation does not carry an HttpOnly state: the cookie binds the return.
        return HttpResponse::json(['authorization_url'=>$link['url']])->withCookie($link['cookie'])->withCookie($link['state_cookie']);
    }

    public function unlink(HttpRequest $request): HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        $this->auth->requireCsrf($request,$principal);
        $input=$request->attribute('json');
        $id=$request->attribute('id');
        if (!is_string($id) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',$id)!==1)
            throw new HttpException(404,'Not Found','not_found');
        $this->accounts->unlink($principal,$id,$input['password'],$input['mfa_code']??null);
        return new HttpResponse(204,'');
    }
}
