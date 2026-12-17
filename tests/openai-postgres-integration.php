#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Real PostgreSQL accounting on a disposable cajeer_test_* database. */
require dirname(__DIR__).'/core/autoload.php';

use Cajeer\Servers\AI\PostgresUsageStore;
use Cajeer\Servers\Config\ConfigRepository;
use Cajeer\Servers\Database\ConnectionFactory;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Database\MigrationRunner;

if (getenv('CAJEER_PG_TEST') !== '1' || !preg_match('/^cajeer_test_[a-z0-9_]+$/D',(string)getenv('CAJEER_PG_TEST_DATABASE')) || !extension_loaded('pdo_pgsql')) {
    fwrite(STDERR, "Refused: disposable PostgreSQL cajeer_test_* and ext-pdo_pgsql required.\n");exit(2);
}
$env=[
 'APP_ENV'=>'local','DB_CONNECTION'=>'pgsql','DB_HOST'=>getenv('CAJEER_PG_TEST_HOST')?:'127.0.0.1',
 'DB_PORT'=>getenv('CAJEER_PG_TEST_PORT')?:'5432','DB_DATABASE'=>getenv('CAJEER_PG_TEST_DATABASE'),
 'DB_USERNAME'=>getenv('CAJEER_PG_TEST_USERNAME')?:'cajeer',
 'DB_PASSWORD'=>getenv('CAJEER_PG_TEST_PASSWORD')?:'',
 'DB_SSLMODE'=>getenv('CAJEER_PG_TEST_SSLMODE')?:'prefer',
];
$before=[];foreach($env as $k=>$v){$before[$k]=getenv($k);putenv($k.'='.$v);}
$count=0;$ids=[];
$check=static function(bool $truth,string $label)use(&$count):void {if(!$truth)throw new RuntimeException('FAIL '.$label);++$count;};
$reject=static function(callable $run,string $label)use($check):void {try{$run();}catch(RuntimeException){$check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);};
$db=null;
try {
 $db=new DatabaseManager(new ConfigRepository(dirname(__DIR__).'/config'),new ConnectionFactory());
 (new MigrationRunner($db,dirname(__DIR__).'/migrations/pgsql'))->run();
 $pdo=$db->connection();
 $check((bool)$pdo->query("SELECT to_regclass('ai_api_usage') IS NOT NULL")->fetchColumn(),'0071 table installed');
 $store=new PostgresUsageStore($db);
 $id=bin2hex(random_bytes(16));$ids[]=$id;
 $store->reserve($id,'gpt-test-1',2_000_000_000,3_000_000_000);
 $check($store->summary()['charged_nano_usd']>=2_000_000_000,'budget reserved before HTTPS');
 $bad=bin2hex(random_bytes(16));
 $reject(fn()=>$store->reserve($bad,'gpt-test-1',2_000_000_000,3_000_000_000),'budget admission rejects excess');
 $check((int)$pdo->query("SELECT count(*) FROM ai_api_usage WHERE id='$bad'")->fetchColumn()===0,'rejected request not persisted');
 $store->complete($id,100_000_000,12,24,'req_fixture');
 $check($pdo->query("SELECT status FROM ai_api_usage WHERE id='$id'")->fetchColumn()==='completed','reconciled after response');
 $check((int)$pdo->query("SELECT input_tokens FROM ai_api_usage WHERE id='$id'")->fetchColumn()===12,'input tokens persisted');
 $id2=bin2hex(random_bytes(16));$ids[]=$id2;
 $store->reserve($id2,'gpt-test-1',2_000_000_000,3_000_000_000);
 $store->reject($id2);
 $check($pdo->query("SELECT status FROM ai_api_usage WHERE id='$id2'")->fetchColumn()==='rejected','4xx budget released');
 $id3=bin2hex(random_bytes(16));$ids[]=$id3;
 $store->reserve($id3,'gpt-test-1',2_000_000_000,3_000_000_000);
 $store->uncertain($id3);
 $check($store->summary()['charged_nano_usd']>=2_100_000_000,'uncertain request reservation retained');
 $reject(fn()=>$store->complete($id3,1,1,1,'bad'),'uncertain cannot be reconciled automatically');
 $check(!in_array('prompt',array_column($pdo->query("SELECT column_name FROM information_schema.columns WHERE table_name='ai_api_usage'")->fetchAll(PDO::FETCH_ASSOC),'column_name'),true),'no prompt column');
 echo "OpenAI real PostgreSQL budget acceptance: {$count} PASS.\n";
}finally{
 if($db!==null){try{foreach($ids as $id){$db->connection()->prepare('DELETE FROM ai_api_usage WHERE id=:id')->execute(['id'=>$id]);}}catch(Throwable){}}
 foreach($before as $k=>$v){if($v===false)putenv($k);else putenv($k.'='.$v);}
}
