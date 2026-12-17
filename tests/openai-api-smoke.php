#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\AI\OpenAIConfig;
use Cajeer\Servers\AI\OpenAIGateway;
use Cajeer\Servers\AI\OpenAIHttpException;
use Cajeer\Servers\AI\ResponsesClient;
use Cajeer\Servers\AI\ResponsesTransport;
use Cajeer\Servers\AI\UsageStore;

final class FakeOpenAIUsage implements UsageStore
{
    public array $rows=[];
    public function reserve(string $id,string $model,int $cost,int $budget):void {
        if($cost+array_sum(array_column($this->rows,'cost'))>$budget)throw new RuntimeException('budget exhausted');
        $this->rows[$id]=['status'=>'reserved','cost'=>$cost,'in'=>0,'out'=>0];
    }
    public function complete(string $id,int $cost,int $in,int $out,string $providerRequestId):void {
        $this->rows[$id]=['status'=>'completed','cost'=>$cost,'in'=>$in,'out'=>$out];
    }
    public function reject(string $id):void {$this->rows[$id]['status']='rejected';$this->rows[$id]['cost']=0;}
    public function uncertain(string $id):void {$this->rows[$id]['status']='uncertain';}
    public function summary():array {return ['month'=>gmdate('Y-m-01'),'charged_nano_usd'=>array_sum(array_column($this->rows,'cost')),'requests'=>count($this->rows)];}
}

$count=0;
$check=static function(bool $truth,string $label)use(&$count):void {if(!$truth)throw new RuntimeException('FAIL '.$label);$count++;};
$reject=static function(callable $run,string $label)use($check):void {
    try{$run();}catch(Throwable){$check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);
};
$tmp=sys_get_temp_dir().'/openai-'.bin2hex(random_bytes(6));
mkdir($tmp,0700);
$keyfile=$tmp.'/key';file_put_contents($keyfile,'sk-fixture-'.bin2hex(random_bytes(20))."\n");chmod($keyfile,0600);
$env=[
 'OPENAI_ENABLED'=>'true','OPENAI_API_KEY_FILE'=>$keyfile,
 'OPENAI_MODEL'=>'gpt-test-1','OPENAI_MAX_OUTPUT_TOKENS'=>'64',
 'OPENAI_MAX_PROMPT_BYTES'=>'2048','OPENAI_REQUEST_TIMEOUT'=>'5',
 'OPENAI_MONTHLY_BUDGET_USD'=>'25.00',
 'OPENAI_INPUT_PRICE_PER_1M_USD'=>'1.000',
 'OPENAI_OUTPUT_PRICE_PER_1M_USD'=>'5.000',
];
$before=[];foreach($env as $key=>$v){$before[$key]=getenv($key);putenv($key.'='.$v);}
try {
    $config=new OpenAIConfig();
    $check($config->model==='gpt-test-1'&&$config->budgetNanoUsd===25_000_000_000,'configuration and exact USD units');
    $check($config->maximumCharge('Hello')===(5+1024)*1000+64*5000,'conservative pre-request budget');
    $reject(fn()=>$config->maximumCharge(''),'empty prompt');
    $reject(fn()=>$config->maximumCharge(str_repeat('x',3000)),'oversized prompt');
    $reject(fn()=>$config->maximumCharge("\xff"),'invalid UTF8 prompt');
    $reject(fn()=>new ResponsesTransport('http://api.openai.com/v1/responses'),'plaintext endpoint denied');
    $reject(fn()=>new ResponsesTransport('https://api.openai.com/v1/responses?url=evil'),'query endpoint denied');
    chmod($keyfile,0644);
    $reject(fn()=>new OpenAIConfig(),'world-readable secret file rejected');
    chmod($keyfile,0600);
    putenv('OPENAI_MONTHLY_BUDGET_USD=0.00');
    $reject(fn()=>new OpenAIConfig(),'zero budget rejected');
    putenv('OPENAI_MONTHLY_BUDGET_USD=25.00');
    putenv('OPENAI_INPUT_PRICE_PER_1M_USD=0');
    $reject(fn()=>new OpenAIConfig(),'zero input price rejected');
    putenv('OPENAI_INPUT_PRICE_PER_1M_USD=1.000');

    if(count($argv)>1){
        $endpoint=$argv[1];$ca=$argv[2];
        $transport=new ResponsesTransport($endpoint,$ca);
        $usage=new FakeOpenAIUsage();
        $gateway=new OpenAIGateway($config,new ResponsesClient($config,$transport),$usage);
        $result=$gateway->ask('hello');
        $check($result['answer']==='Hello from HTTPS fixture','text from real TLS response');
        $check($result['input_tokens']===7&&$result['output_tokens']===6,'real token usage parsed');
        $check($result['charged_nano_usd']===7*1000+6*5000,'actual token charge');
        $check(end($usage->rows)['status']==='completed','budget reconciled after successful request');
        $result=$gateway->ask('retry');
        $check($result['answer']==='Hello from HTTPS fixture','429 retried once');
        $beforeCount=count($usage->rows);
        $reject(fn()=>$gateway->ask('error-401'),'401 rejected');
        $check(count($usage->rows)===$beforeCount+1&&end($usage->rows)['status']==='rejected','401 releases budget');
        $reject(fn()=>$gateway->ask('server-failure'),'503 rejected without unsafe retry');
        $check(end($usage->rows)['status']==='uncertain','503 conservatively retains budget');
        $reject(fn()=>$gateway->ask('malformed'),'missing token usage rejected');
        $check(end($usage->rows)['status']==='uncertain','malformed response retains budget');
        $reject(fn()=>$gateway->ask('redirect'),'redirect never followed');
        $check(end($usage->rows)['status']==='uncertain','redirect retains reservation');
        $reject(fn()=>$gateway->ask('over-budget-response'),'token accounting anomaly rejected');
        $check(end($usage->rows)['status']==='reserved','over-budget charge never releases reserve');
        $reject(fn()=>$gateway->ask('oversize'),'oversized HTTPS response rejected');
        $check(end($usage->rows)['status']==='uncertain','oversize retains reserve');
        $check($usage->summary()['requests']===8,'all requests accounted');
    }
    echo "OpenAI API smoke: {$count} PASS.\n";
} finally {
    foreach($before as $key=>$val){if($val===false)putenv($key);else putenv($key.'='.$val);}
    @unlink($keyfile);@rmdir($tmp);
}
