<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

interface UsageStore
{
    public function reserve(string $id, string $model, int $nanoUsd, int $budgetNanoUsd): void;
    public function complete(string $id, int $nanoUsd, int $inputTokens, int $outputTokens, string $providerRequestId): void;
    public function reject(string $id): void;
    public function uncertain(string $id): void;
    /** @return array{month:string,charged_nano_usd:int,requests:int} */
    public function summary(): array;
}
