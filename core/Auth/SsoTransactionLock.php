<?php
declare(strict_types=1);

namespace Cajeer\Servers\Auth;

use PDO;

/**
 * PostgreSQL transaction-scoped ordering between OIDC login and signed logout.
 * No global mutex and no stored plaintext provider session identifiers.
 */
final class SsoTransactionLock
{
    public static function lock(PDO $pdo, string $issuer, ?string $subject, ?string $sid): void
    {
        if (!$pdo->inTransaction()) throw new \LogicException('SSO lock requires a transaction.');
        $ids=[];
        // Domain-separated keys and stable order avoid deadlocks for a sub+sid event.
        if ($subject!==null) $ids[]=self::key('subject', $issuer, $subject);
        if ($sid!==null) $ids[]=self::key('sid', $issuer, $sid);
        sort($ids, SORT_STRING);
        $stmt=$pdo->prepare('SELECT pg_advisory_xact_lock(CAST(:key AS bigint))');
        foreach ($ids as $key) $stmt->execute(['key'=>$key]);
    }

    private static function key(string $kind, string $issuer, string $value): string
    {
        // 60-bit positive integer, safe across PHP platforms with 64-bit PDO pgsql.
        return (string)hexdec(substr(hash('sha256', "cajeer-sso\0".$kind."\0".$issuer."\0".$value),0,15));
    }
}
