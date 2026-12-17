<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use Cajeer\Servers\Config\EnvironmentLoader;
use RuntimeException;

/** Operator-controlled OpenAI Responses configuration. Never load credentials from HTTP input. */
final readonly class OpenAIConfig
{
    public string $apiKey;
    public string $model;
    public int $timeout;
    public int $maxOutputTokens;
    public int $maxPromptBytes;
    public int $budgetNanoUsd;
    public int $inputNanoUsdPerToken;
    public int $outputNanoUsdPerToken;

    public function __construct()
    {
        if (EnvironmentLoader::getString('OPENAI_ENABLED', 'false') !== 'true') {
            throw new RuntimeException('OpenAI integration is disabled.');
        }
        $this->model = EnvironmentLoader::getString('OPENAI_MODEL');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:-]{1,79}$/D', $this->model)) {
            throw new RuntimeException('OPENAI_MODEL must name an operator-approved model.');
        }
        $this->timeout = self::boundedInt('OPENAI_REQUEST_TIMEOUT', '30', 5, 120);
        $this->maxOutputTokens = self::boundedInt('OPENAI_MAX_OUTPUT_TOKENS', '512', 16, 4096);
        $this->maxPromptBytes = self::boundedInt('OPENAI_MAX_PROMPT_BYTES', '16384', 128, 65536);
        $this->budgetNanoUsd = self::decimal('OPENAI_MONTHLY_BUDGET_USD', 2, 10_000_000, 100000);
        // USD per 1M tokens with 3 decimal places converts to nano-USD per token.
        // Cached-input discounts are intentionally ignored when accounting for budget.
        $this->inputNanoUsdPerToken = self::decimal('OPENAI_INPUT_PRICE_PER_1M_USD', 3, 1, 1000);
        $this->outputNanoUsdPerToken = self::decimal('OPENAI_OUTPUT_PRICE_PER_1M_USD', 3, 1, 1000);
        $path = EnvironmentLoader::getString('OPENAI_API_KEY_FILE');
        if ($path === '' || !str_starts_with($path, '/') || is_link($path) || !is_file($path)
            || !is_readable($path) || (fileperms($path) & 0077) !== 0
            || (filesize($path) ?: 0) > 4096 || (stat($path)['nlink'] ?? 0) !== 1) {
            throw new RuntimeException('OPENAI_API_KEY_FILE must be an absolute private regular 0600 file.');
        }
        $secret = file_get_contents($path);
        if (!is_string($secret) || strlen(trim($secret)) < 20 || strlen(trim($secret)) > 2048
            || preg_match('/[\x00-\x20\x7f]/', trim($secret))) {
            throw new RuntimeException('Invalid OpenAI API key file.');
        }
        $this->apiKey = trim($secret);
    }

    public function maximumCharge(string $prompt): int
    {
        $length = strlen($prompt);
        if ($length === 0 || $length > $this->maxPromptBytes || !preg_match('//u', $prompt)) {
            throw new RuntimeException('Prompt must be nonempty UTF-8 within OPENAI_MAX_PROMPT_BYTES.');
        }
        // Conservative bound: one input token per UTF-8 byte plus protocol overhead.
        return ($length + 1024) * $this->inputNanoUsdPerToken
            + $this->maxOutputTokens * $this->outputNanoUsdPerToken;
    }

    private static function boundedInt(string $key, string $default, int $min, int $max): int
    {
        $v = EnvironmentLoader::getString($key, $default);
        if (!preg_match('/^(?:0|[1-9][0-9]*)$/D', $v) || strlen($v) > 9 || (int)$v < $min || (int)$v > $max) {
            throw new RuntimeException('Invalid integer setting: ' . $key);
        }
        return (int)$v;
    }

    private static function decimal(string $key, int $places, int $factor, int $maxUsd): int
    {
        $v = EnvironmentLoader::getString($key);
        if (!preg_match('/^(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,' . $places . '}))?$/D', $v, $m)) {
            throw new RuntimeException('Invalid positive USD amount: ' . $key);
        }
        $fraction = str_pad($m[2] ?? '', $places, '0');
        $units = (int)$m[1] * (10 ** $places) + (int)$fraction;
        if ($units < 1 || (int)$m[1] > $maxUsd) throw new RuntimeException('USD amount out of range: ' . $key);
        return $units * $factor;
    }
}
