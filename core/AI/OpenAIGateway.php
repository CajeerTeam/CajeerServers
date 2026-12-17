<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use RuntimeException;
use Throwable;

/** Real paid request pipeline: budget reservation -> HTTPS -> durable reconciliation. */
final readonly class OpenAIGateway
{
    public function __construct(
        private OpenAIConfig $config,
        private ResponsesClient $client,
        private UsageStore $usage,
    ) {}

    /** @return array{answer:string,response_id:string,request_id:string,input_tokens:int,output_tokens:int,model:string,charged_nano_usd:int} */
    public function ask(string $prompt): array
    {
        $estimate = $this->config->maximumCharge($prompt);
        $id = bin2hex(random_bytes(16));
        $this->usage->reserve($id, $this->config->model, $estimate, $this->config->budgetNanoUsd);
        $attempt = 0;
        try {
            while (true) {
                try {
                    $result = $this->client->complete($prompt, $id);
                    break;
                } catch (OpenAIHttpException $error) {
                    // 429 is explicitly rejected; retry only once within a bounded time.
                    if ($error->httpStatus !== 429 || ++$attempt >= 2) throw $error;
                    usleep(max(1, $error->retryAfter) * 1000000);
                }
            }
            $charge = $result['input_tokens'] * $this->config->inputNanoUsdPerToken
                + $result['output_tokens'] * $this->config->outputNanoUsdPerToken;
            // Unexpected usage must NOT silently release the reserved budget. The operator
            // must resolve the accounting anomaly before other requests use the quota.
            if ($charge > $estimate) throw new RuntimeException('OpenAI usage exceeded reserved token budget.');
            $this->usage->complete($id, $charge, $result['input_tokens'], $result['output_tokens'], $result['request_id']);
            return $result + ['charged_nano_usd'=>$charge];
        } catch (Throwable $error) {
            // 4xx responses are known non-billed; connection failures, 5xx and malformed
            // responses are uncertain and retain their original budget reservation.
            try {
                if ($error instanceof OpenAIHttpException && $error->definitelyUnbilled()) {
                    $this->usage->reject($id);
                } elseif (!isset($result)) {
                    $this->usage->uncertain($id);
                }
            } catch (Throwable) {
                // The original reservation remains in PostgreSQL on reconciliation failure.
                error_log('CajeerServers: OpenAI usage reconciliation failed.');
            }
            throw $error;
        }
    }
}
