<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use Cajeer\Servers\Database\DatabaseManager;
use PDO;
use RuntimeException;

/** Durable, concurrent hard budget admission. Stores token counts, never prompts or API secrets. */
final readonly class PostgresUsageStore implements UsageStore
{
    public function __construct(private DatabaseManager $database)
    {
        if ($database->driver() !== 'pgsql') throw new RuntimeException('OpenAI usage requires PostgreSQL.');
    }

    public function reserve(string $id, string $model, int $nanoUsd, int $budgetNanoUsd): void
    {
        if ($nanoUsd < 1 || $budgetNanoUsd < 1 || !preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('Invalid OpenAI usage reservation.');
        }
        $month = gmdate('Y-m-01');
        $this->database->transaction(static function (PDO $pdo) use ($id, $model, $nanoUsd, $budgetNanoUsd, $month): void {
            // Every caller locks the same PostgreSQL transaction advisory key before admission.
            $pdo->query('SELECT pg_advisory_xact_lock(1128352282, 1095326977)');
            $q = $pdo->prepare('SELECT COALESCE(SUM(charged_nano_usd),0)::bigint FROM ai_api_usage WHERE month=:month');
            $q->execute(['month' => $month]);
            $spent = (int)$q->fetchColumn();
            if ($spent > $budgetNanoUsd || $nanoUsd > $budgetNanoUsd - $spent) {
                throw new RuntimeException('OpenAI monthly budget exhausted; request not sent.');
            }
            $q = $pdo->prepare('INSERT INTO ai_api_usage(id,month,model,status,charged_nano_usd) VALUES(:id,:month,:model,\'reserved\',:cost)');
            $q->execute(['id'=>$id, 'month'=>$month, 'model'=>$model, 'cost'=>$nanoUsd]);
        });
    }

    public function complete(string $id, int $nanoUsd, int $inputTokens, int $outputTokens, string $providerRequestId): void
    {
        if ($nanoUsd < 0 || $inputTokens < 0 || $outputTokens < 0) throw new RuntimeException('Invalid OpenAI usage measurement.');
        $this->update($id, 'completed', $nanoUsd, $inputTokens, $outputTokens, $providerRequestId);
    }

    public function reject(string $id): void { $this->update($id, 'rejected', 0, 0, 0, ''); }

    public function uncertain(string $id): void
    {
        $pdo = $this->database->connection();
        $stmt = $pdo->prepare("UPDATE ai_api_usage SET status='uncertain', completed_at=clock_timestamp() WHERE id=:id AND status='reserved'");
        $stmt->execute(['id'=>$id]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('OpenAI usage entry not found.');
    }

    /** @return array{month:string,charged_nano_usd:int,requests:int} */
    public function summary(): array
    {
        $month = gmdate('Y-m-01');
        $q = $this->database->connection()->prepare('SELECT COALESCE(SUM(charged_nano_usd),0)::bigint AS charged, COUNT(*)::bigint AS requests FROM ai_api_usage WHERE month=:month');
        $q->execute(['month'=>$month]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return ['month'=>$month, 'charged_nano_usd'=>(int)($row['charged']??0), 'requests'=>(int)($row['requests']??0)];
    }

    private function update(string $id, string $status, int $cost, int $in, int $out, string $providerId): void
    {
        $q = $this->database->connection()->prepare(<<<'SQL'
UPDATE ai_api_usage SET status=:status,charged_nano_usd=:cost,input_tokens=:input_tokens,
    output_tokens=:output_tokens,provider_request_id=:request_id,completed_at=clock_timestamp()
WHERE id=:id AND status='reserved'
SQL);
        $q->execute(['status'=>$status,'cost'=>$cost,'input_tokens'=>$in,'output_tokens'=>$out,
            'request_id'=>$providerId, 'id'=>$id]);
        if ($q->rowCount() !== 1) throw new RuntimeException('OpenAI usage entry not found.');
    }
}
