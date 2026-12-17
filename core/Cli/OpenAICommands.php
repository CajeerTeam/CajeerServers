<?php
declare(strict_types=1);

namespace Cajeer\Servers\Cli;

use Cajeer\Servers\AI\OpenAIConfig;
use Cajeer\Servers\AI\OpenAIGateway;
use Cajeer\Servers\AI\PostgresUsageStore;
use Cajeer\Servers\AI\ResponsesClient;
use Cajeer\Servers\AI\ResponsesTransport;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Kernel\Application;
use RuntimeException;

/** Operator CLI. No user-supplied network endpoints, model, key, or shell execution. */
final readonly class OpenAICommands
{
    public function __construct(private Application $app) {}

    /** @param list<string> $argv */
    public function run(string $command, array $argv): int
    {
        $options = array_slice($argv, 2);
        if (count($options) !== count(array_unique($options)) || array_diff($options, ['--json']) !== []) {
            throw new RuntimeException('Usage: ai:ask|ai:doctor|ai:usage [--json]. ai:ask reads UTF-8 prompt from stdin.');
        }
        $json = in_array('--json', $options, true);
        $config = new OpenAIConfig();
        $ledger = new PostgresUsageStore($this->app->container()->get(DatabaseManager::class));
        if ($command === 'ai:usage') {
            $report = $ledger->summary();
            $report['budget_nano_usd'] = $config->budgetNanoUsd;
            $this->output($report, $json);
            return 0;
        }
        if ($command === 'ai:doctor') {
            $prompt = 'Respond with exactly OK.';
        } else {
            if (stream_isatty(STDIN)) throw new RuntimeException('ai:ask requires a UTF-8 prompt on stdin, not command-line arguments.');
            $prompt = stream_get_contents(STDIN, $config->maxPromptBytes + 1);
            if (!is_string($prompt)) throw new RuntimeException('Cannot read OpenAI input.');
            $prompt = trim($prompt);
        }
        $gateway = new OpenAIGateway($config,
            new ResponsesClient($config, new ResponsesTransport()), $ledger);
        $answer = $gateway->ask($prompt);
        if ($command === 'ai:doctor') {
            // Never print the input or output text of the paid probe.
            $this->output(['ok'=>true,'model'=>$answer['model'],
                'request_id'=>$answer['request_id'], 'input_tokens'=>$answer['input_tokens'],
                'output_tokens'=>$answer['output_tokens']], $json);
        } elseif ($json) {
            $this->output($answer, true);
        } else {
            fwrite(STDOUT, $answer['answer'] . "\n");
            fwrite(STDERR, "OpenAI usage: {$answer['input_tokens']} input / {$answer['output_tokens']} output tokens.\n");
        }
        return 0;
    }

    /** @param array<string,mixed> $report */
    private function output(array $report, bool $json): void
    {
        if ($json) {
            fwrite(STDOUT, json_encode($report, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n");
            return;
        }
        foreach ($report as $key => $value) {
            fwrite(STDOUT, $key . ': ' . (is_bool($value) ? ($value?'yes':'no') : (string)$value) . "\n");
        }
    }
}
