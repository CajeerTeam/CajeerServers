#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/autoload.php';
use Cajeer\Servers\AI\ResponsesTransport;

if (count($argv)!==4) exit(2);
[$unused,$localhost,$ip,$ca]=$argv;
$id=bin2hex(random_bytes(16));
$count=0;
foreach([[$localhost,null],[$ip,$ca]] as [$url,$trust]) {
    try {
        (new ResponsesTransport($url,$trust))->send('{"test":true}','sk-fixture-secret',$id,3);
    } catch (RuntimeException) {++$count;continue;}
    fwrite(STDERR,"TLS peer or hostname verification bypassed\n");exit(1);
}
if($count!==2)exit(1);
echo "OpenAI untrusted CA and hostname mismatch rejected: 2 PASS.\n";
