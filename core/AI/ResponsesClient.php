<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use RuntimeException;

/** Synchronous text-only Responses API; tools and provider-side response storage are disabled. */
final readonly class ResponsesClient
{
    public function __construct(private OpenAIConfig $config, private ResponsesTransport $transport) {}

    /** @return array{answer:string,response_id:string,request_id:string,input_tokens:int,output_tokens:int,model:string} */
    public function complete(string $prompt, string $requestId): array
    {
        $this->config->maximumCharge($prompt);
        $body = json_encode([
            'model' => $this->config->model,
            'input' => $prompt,
            'store' => false,
            'max_output_tokens' => $this->config->maxOutputTokens,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $result = $this->transport->send($body, $this->config->apiKey, $requestId, $this->config->timeout);
        if ($result['status'] !== 200) {
            throw new OpenAIHttpException($result['status'], $result['retry_after']);
        }
        $data = json_decode($result['body'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['status'] ?? null) !== 'completed'
            || !is_string($data['id'] ?? null) || strlen($data['id']) > 256
            || !is_array($data['usage'] ?? null)) {
            throw new RuntimeException('OpenAI response is incomplete; reserved budget is retained.');
        }
        $in = $data['usage']['input_tokens'] ?? null;
        $out = $data['usage']['output_tokens'] ?? null;
        if (!is_int($in) || !is_int($out) || $in < 0 || $out < 0 || $in > 1_000_000 || $out > 1_000_000) {
            throw new RuntimeException('OpenAI response lacks valid token accounting.');
        }
        $answer = '';
        foreach (($data['output'] ?? []) as $item) {
            if (!is_array($item) || ($item['type'] ?? null) !== 'message') continue;
            foreach (($item['content'] ?? []) as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    $answer .= $part['text'];
                    if (strlen($answer) > 1_048_576) throw new RuntimeException('OpenAI answer is too large.');
                }
            }
        }
        if (trim($answer) === '') throw new RuntimeException('OpenAI returned no completed text answer.');
        return [
            'answer' => $answer, 'response_id' => $data['id'],
            'request_id' => $result['request_id'], 'input_tokens' => $in,
            'output_tokens' => $out, 'model' => $this->config->model,
        ];
    }
}
