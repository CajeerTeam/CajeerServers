<?php
declare(strict_types=1);
namespace Cajeer\Servers\Auth\Oidc;

use Cajeer\Servers\Config\EnvironmentLoader;
use Cajeer\Servers\Database\DatabaseManager;
use PDO;

/** Live provider policy; values are loaded from PostgreSQL for each security decision. */
final class IdentityPolicy
{
    public function __construct(private readonly DatabaseManager $database) {}

    /** @return array{external_login_enabled:bool,linking_enabled:bool,registration_enabled:bool,updated_at:string} */
    public function current(?PDO $pdo = null, bool $lock = false): array
    {
        $pdo ??= $this->database->connection();
        $sql='SELECT external_login_enabled,linking_enabled,registration_enabled,updated_at::text FROM auth_identity_policy WHERE id=1';
        if ($lock) $sql.=' FOR UPDATE';
        $stmt=$pdo->query($sql);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new \RuntimeException('External identity policy missing: migration 0070 required.');
        foreach (['external_login_enabled','linking_enabled','registration_enabled'] as $name)
            $row[$name]=in_array($row[$name],[true,1,'1','t'],true);
        return $row;
    }

    /** Live database policy must never override the operator's disabled provider flag. */
    public function allows(string $operation, ?PDO $pdo = null, bool $lock = false): bool
    {
        if (EnvironmentLoader::getString('SKIF4ER_ID_ENABLED','false')!=='true') return false;
        $policy=$this->current($pdo,$lock);
        return match($operation) {
            'login'=>$policy['external_login_enabled'],
            'link'=>$policy['external_login_enabled'] && $policy['linking_enabled'],
            'register'=>$policy['external_login_enabled'] && $policy['registration_enabled']
                && EnvironmentLoader::getString('SKIF4ER_ID_AUTO_REGISTER','false')==='true',
            default=>throw new \InvalidArgumentException('Unsupported external authentication policy operation.'),
        };
    }
}
