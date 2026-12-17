<?php
declare(strict_types=1);
namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Auth\AuthenticationService;
use Cajeer\Servers\Runtime\HttpRequest;
use Cajeer\Servers\Runtime\HttpResponse;

/** Session-only CSRF/RBAC-gated admin endpoints. No bearer-token administration. */
final class IdentityAdministrationController
{
    public function __construct(private readonly AuthenticationService $auth,private readonly IdentityAdministration $admin,
        private readonly \Cajeer\Servers\Kernel\ServiceContainer $container) {}

    public function policy(HttpRequest $request):HttpResponse
    { return HttpResponse::json(['data'=>$this->admin->policy($this->auth->authenticate($request,sessionOnly:true))]); }

    public function identities(HttpRequest $request):HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        $limit=self::number($request,'limit',50);$offset=self::number($request,'offset',0);
        return HttpResponse::json(['data'=>$this->admin->identities($principal,$limit,$offset)]);
    }

    public function setPolicy(HttpRequest $request):HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        $this->auth->requireCsrf($request,$principal);
        $data=$request->attribute('json');
        $settings=array_intersect_key($data,array_flip(['external_login_enabled','linking_enabled','registration_enabled']));
        $updated=$this->admin->updatePolicy($principal,$settings,$data['password'],$data['mfa_code']??null);
        return HttpResponse::json(['data'=>$updated]);
    }
    public function setIdentity(HttpRequest $request):HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);$this->auth->requireCsrf($request,$principal);
        $data=$request->attribute('json');$this->admin->updateIdentity($principal,(string)$request->attribute('id'),$data['enabled'],$data['password'],$data['mfa_code']??null);
        return new HttpResponse(204,'');
    }
    public function unlink(HttpRequest $request):HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);$this->auth->requireCsrf($request,$principal);
        $data=$request->attribute('json');$this->admin->unlink($principal,(string)$request->attribute('id'),$data['password'],$data['mfa_code']??null);
        return new HttpResponse(204,'');
    }
    public function probe(HttpRequest $request):HttpResponse
    {
        $principal=$this->auth->authenticate($request,sessionOnly:true);
        // Only allow an operator to execute live external network diagnostics.
        $this->admin->policy($principal);
        if (\Cajeer\Servers\Config\EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false')!=='true')
            throw new \Cajeer\Servers\Http\Exception\HttpException(409,'Provider is not configured.','provider_disabled');
        return HttpResponse::json(['data'=>$this->container->get(SkiF4erProvider::class)->probe()]);
    }
    private static function number(HttpRequest $request,string $key,int $default):int
    {
        $v=$request->query[$key]??$default;
        if(is_int($v))return $v;
        if(!is_string($v) || preg_match('/^[0-9]{1,5}$/D',$v)!==1)
            throw new \Cajeer\Servers\Http\Exception\HttpException(422,'Invalid pagination.','validation_failed');
        return (int)$v;
    }
}
