<?php
declare(strict_types=1);

namespace Cajeer\Servers\Cli;

use Cajeer\Servers\Kernel\Application;
use Cajeer\Servers\Database\DatabaseManager;
use Cajeer\Servers\Database\MigrationRunner;
use Cajeer\Servers\Kernel\ServiceContainer;
use Cajeer\Servers\Runtime\RuntimeDiagnostics;
use Cajeer\Servers\Logging\JsonLogger;
use Throwable;
use Cajeer\Servers\Installer\InstallService;
use Cajeer\Servers\Installer\InstallCommand;
use Cajeer\Servers\Release\DeploymentVerifier;

/** CLI functionality shipped in 0.1.1; future commands fail, not fake success. */
final class CommandRunner
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $command = $argv[1] ?? 'help';
        if ($command === '--help' || $command === '-h') {
            $command = 'help';
        }
        $this->app->errors()->mode('cli');
        $lease = null;
        try {
            $maintenance = new \Cajeer\Servers\Update\Maintenance($this->app->basePath());
            if ($command==='auth:recover-local') return (new LocalAccessRecoveryCommands($this->app))->recover($argv);
            if (in_array($command, ['maintenance:status','maintenance:enable','maintenance:disable','upgrade:apply','upgrade:restore'], true)) {
                return (new UpgradeCommands($this->app))->run($command, $argv);
            }
            if ($command==='inventory:repair') return (new InventoryCommands($this->app))->run($command,$argv);
            // Read-only diagnostics remain available while a failed upgrade is offline.
            if ($command==='release:check' && ($maintenance->active() || $maintenance->requiresUpgrade())) {
                // Inspect the actual offline deployment before admitting traffic.
                return $maintenance->drainExclusive(fn()=>$this->releaseCheck($argv),10);
            }
            if ($command==='inventory:integrity' && ($maintenance->active() || $maintenance->requiresUpgrade())) {
                return $maintenance->exclusive(fn()=>(new InventoryCommands($this->app))->run($command,$argv),10);
            }
            if (!in_array($command, ['help','version','--version','-V','health:live','install:status','backup:key:generate','backup:verify','backup:scheduled','backup:restore','backup:drill'], true)) $lease = $maintenance->shared();
            return match ($command) {
                'help' => $this->help(),
                'version', '--version', '-V' => $this->version(),
                'about' => $this->about(),
                'config:get' => $this->getConfig($argv[2] ?? ''),
                'config:check', 'env:check', 'doctor' => $this->doctor(in_array('--json', $argv, true)),
                'self:test' => $this->selfTest(),
                'release:check' => $this->releaseCheck($argv),
                'skif4er:doctor' => $this->skiF4erDoctor(in_array('--json', $argv, true)),
                'ai:ask', 'ai:doctor', 'ai:usage' => (new OpenAICommands($this->app))->run($command, $argv),
                'skif4er:link' => (new SkiF4erIdentityCommands($this->app))->link($argv),
                'install' => (new InstallCommand(new InstallService($this->app->basePath())))->run($argv),
                'install:web-token' => $this->webInstallToken(),
                'install:status' => $this->installStatus(in_array('--json', $argv, true), in_array('--database', $argv, true)),
                'install:recover' => $this->installRecover(),
                'install:check' => $this->installCheck(in_array('--json', $argv, true), in_array('--database', $argv, true)),
                'database:check', 'db:check' => $this->databaseCheck(in_array('--json', $argv, true)),
                'migrate' => $this->migrate($argv),
                'migrate:status' => $this->migrationStatus(in_array('--json', $argv, true)),
                'migrate:pending' => $this->migrationPending(in_array('--json', $argv, true)),
                'migrate:validate', 'schema:check' => $this->migrationValidate(in_array('--json', $argv, true)),
                'cache:check', 'cache:get', 'cache:put', 'cache:delete',
                'queue:push', 'queue:work', 'queue:status', 'queue:failed', 'queue:retry', 'queue:prune',
                'scheduler:add', 'scheduler:list', 'scheduler:outbox', 'scheduler:run', 'scheduler:enable', 'scheduler:disable',
                'storage:check', 'storage:put', 'storage:get', 'storage:exists', 'storage:delete' => (new InfrastructureCommands($this->app))->run($command, $argv),
                'health', 'health:live', 'health:ready', 'doctor:deep', 'system:report', 'metrics:render', 'openapi:lint', 'queue:stats', 'scheduler:stats', 'security:prune' => (new OperationalCommands($this->app))->run($command, $argv),
                'inventory:preflight', 'inventory:constraints', 'inventory:integrity' => (new InventoryCommands($this->app))->run($command, $argv),
                'vault:key:generate', 'vault:key:status', 'vault:key:rotate', 'vault:init', 'vault:check', 'vault:probe' => (new VaultCommands($this->app))->run($command, $argv),
                'backup:key:generate', 'backup:create', 'backup:verify', 'backup:restore', 'backup:scheduled', 'backup:drill' => (new BackupCommands($this->app))->run($command, $argv),
                'collection:doctor', 'scripts:retain', 'data-export:deliver', 'data-export:work', 'data-export:retain', 'ingestion:work', 'ingestion:retain', 'metrics:retain', 'collection:plans', 'collection:plan-run', 'collection:plan-redrive', 'collection:plan-pause', 'collection:plan-resume', 'collection:list', 'collection:run', 'collection:status', 'connector:doctor', 'connector:sync', 'connector:tick', 'connector:run', 'connector:status', 'connector:cancel', 'connector:work' => (new ConnectorCommands($this->app))->run($command,$argv),
                'syslog:listen' => $this->syslog($argv[2]??''),
                'system-events:retain' => $this->eventRetention($argv[2]??'30'),
                'scripts:run', 'scripts:work' => $this->scriptWork($argv[2]??'20'),
                'update:check' => $this->unavailable($command),
                default => $this->unknown($command),
            };
        } catch (Throwable $error) {
            fwrite(STDERR, $this->app->errors()->cliMessage($error));
            return 1;
        } finally { if (is_resource($lease)) fclose($lease); }
    }

    private function skiF4erDoctor(bool $json): int
    {
        $provider = new \Cajeer\Servers\Auth\Oidc\SkiF4erProvider(new \Cajeer\Servers\Auth\Oidc\SkiF4erConfig());
        $report = $provider->probe();
        fwrite(STDOUT, $json ? json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
            : "SkiF4er ID OIDC discovery, TLS and JWKS OK: " . $report['issuer'] . "\n");
        return 0;
    }

    private function syslog(string $path):int
    {
        $config=\Cajeer\Servers\Events\SyslogReceiver::config($path);
        \Cajeer\Servers\Events\SyslogReceiver::forDatabase($this->app->container()->get(DatabaseManager::class))->run($config);
        return 0;
    }
    private function eventRetention(string $days):int
    {
        if(!preg_match('/^[1-9][0-9]{0,2}$/D',$days)||(int)$days>365)throw new \InvalidArgumentException('Invalid retention days.');
        $db=$this->app->container()->get(DatabaseManager::class);
        $count=\Cajeer\Servers\Events\EventStore::retain($db->connection(),(int)$days);
        echo json_encode(['deleted'=>$count],JSON_THROW_ON_ERROR)."\n";return 0;
    }
    private function scriptWork(string $limit):int
    {
        if(!preg_match('/^(?:[1-9]|[1-9][0-9]|100)$/D',$limit))throw new \InvalidArgumentException('Invalid script worker limit.');
        $count=$this->app->container()->get(\Cajeer\Servers\Script\ScriptExecution::class)->work((int)$limit);
        echo json_encode(['processed'=>$count],JSON_THROW_ON_ERROR)."\n";return 0;
    }

    private function help(): int
    {
        fwrite(STDOUT, <<<'TEXT'
CajeerServers CLI

Рабочие команды:
  help                 Список доступных команд
  ai:ask [--json]       Реальный запрос OpenAI Responses API (prompt через stdin)
  ai:doctor [--json]    Платная проверка OpenAI API и PostgreSQL-учета
  ai:usage [--json]     Расход и бюджет OpenAI за текущий UTC-месяц
  skif4er:doctor [--json]  Проверить реальный OIDC discovery и JWKS по HTTPS
  skif4er:link --user-id=UUID --subject-file=/private/subject.txt  Операторская привязка проверенной личности
  auth:recover-local --user-id=UUID --password-file=/secure/password [--reset-mfa --acknowledge-mfa-loss]  Offline восстановление администратора
  php bin/script-sign.php generate <private-file>  Офлайн-ключ Ed25519
  php bin/script-sign.php sign <private-file> <signing-bytes-file>  Подпись версии
  scripts:work [max-jobs]                     Обработать очередь утверждённых скриптов (non-root)
  collection:doctor [--json]                  Проверить готовность сбора данных
  scripts:retain [limit]                     Очистить завершённую историю скриптов
  data-export:deliver <actor> <target> <export>   Подписанная HTTPS-доставка
  data-export:work [limit]                   Обработать выгрузки
  data-export:retain [limit]                 Очистить выгрузки
  ingestion:work [limit]                      Обработать входящие batches
  ingestion:retain [limit]                    Очистить историю ingestion
  syslog:listen <private-config>              Принимать Syslog (TLS / TCP / UDP)
  system-events:retain [days]                  Удалить просроченные события
  metrics:retain [limit]                       Удалить просроченные samples
  collection:plans <actor> <target>              Планы сбора
  collection:plan-run <actor> <target> <plan> <key>  Запустить план
  collection:plan-redrive <actor> <target> <plan> <key> <run>  Повторить сбор
  collection:plan-pause / collection:plan-resume <actor> <target> <plan>
  collection:list                              Реестр коллекторов
  collection:run <actor> <target> <grant> <key> <collector>  Поставить сбор
  collection:status <actor> <target> <run>       Результат сбора
  connector:doctor [--json]                   Проверить готовность коннекторов
  connector:run <actor> <target> <grant> <key>  Поставить задачу
  connector:status <actor> <target> <run>       Статус задачи
  connector:cancel <actor> <target> <run>       Отменить задачу
  connector:tick / connector:sync              Поставить due задачи
  connector:work [max-jobs]                     Обработать очередь connectors (PostgreSQL)
  version              Версия приложения
  about                Информация об установленном runtime
  env:check            Проверка конфигурации окружения и runtime
  config:check         То же, что env:check
  config:get <key>     Прочитать несекретное значение конфигурации
  doctor [--json]      Проверить PHP, расширения, storage и конфигурацию
  maintenance:status   Статус режима обслуживания и upgrade
  maintenance:enable   Остановить допуск запросов и задач (после drain)
  upgrade:apply        --previous=/old/release --archive=/secure/pre-upgrade.cjdr --key-file=/secure/backup.key --offline
  upgrade:restore      --key-file=PATH --target-db=NAME --confirm-target=NAME --storage-target=PATH --recovery-target=PATH --offline
  maintenance:disable  Проверить готовность и открыть приложение
  install:check        Реальная проверка предпосылок установщика [--database] [--json]
  install:status       Текущий статус установки [--database] [--json]
  install:recover      Восстановить локальный marker из подтверждённой PostgreSQL-записи
  install:web-token    Сгенерировать одноразовый код для Web Installer
  install             Установка PostgreSQL, миграции и первого администратора
                      --admin-email=... --admin-name=... --admin-password-file=/private/file
                      --url=https://... --db-host=... --db-database=... --db-username=...
                      --db-password-file=/private/file (не передавать пароль в аргументах)
  self:test            Самопроверка bootstrap, DI и конфигурации
  inventory:preflight [--json] [--strict]  Проверить реальные записи и схему Inventory без изменений
  inventory:constraints [--json] [--apply]  Просмотреть / валидировать NOT VALID ограничения Inventory
  inventory:integrity [--json] [--deep]  Проверка согласованности CMDB (только чтение)
  inventory:repair --workspace=UUID [--apply --confirm=SHA256]  Offline repair missing manual provenance
  vault:key:generate   --output=/private/vault.key; сохраняет ключ только в файл с правами 0600
  vault:key:status     Проверить конфигурацию ключа без обращения к PostgreSQL
  vault:key:rotate     --next-key-file=/private/new.key --confirm-offline; транзакционное переоборачивание DEK
  vault:init           Однократная регистрация verifier ключа в PostgreSQL после миграций
  vault:check          Проверить ключ и зашифрованный verifier из PostgreSQL
  vault:probe          Транзакционно записать и прочитать зашифрованный тестовый секрет (ROLLBACK)
  backup:key:generate --output=/private/backup.key  Создать автономный ключ шифрования 0600
  backup:create --output=/secure/backup.cjdr [--key-file=/private/backup.key] [--db-only]
                      Потоковый шифрованный pg_dump, файлы и секреты для полного DR
  backup:drill --offline --archive=FILE --target-db=cajeer_drill_NAME --confirm-target=cajeer_drill_NAME
      --storage-target=/new/storage --recovery-target=/new/secrets
  backup:scheduled --offline [--directory=/secure/backups] [--offsite=/mnt/offsite] [--keep=7]
  backup:verify --archive=/secure/backup.cjdr [--key-file=/private/backup.key]
                      Проверить AEAD целиком и SHA-256 каждого объекта/дампа
  backup:restore --archive=/secure/backup.cjdr --target-db=NEW_EMPTY_DB
                 --confirm-target=NEW_EMPTY_DB --offline
                 --storage-target=/new/storage --recovery-target=/private/recovered
                      Только offline restore в пустую PostgreSQL DB и новые каталоги
  release:check        Проверить метаданные, runtime и обязательные части релиза
  release:check --strict [--json]  Проверить production DB, миграции, Redis, Nuxt build и lockfiles
  database:check       Проверить реальное подключение к БД
  migrate              Выполнить неприменённые PostgreSQL миграции
  migrate --dry-run    Показать план без изменения БД
  migrate:status       Статус каждой миграции (--json)
  migrate:pending      Список ожидающих миграций (--json)
  migrate:validate     Проверить SQL и checksum журнал (--json)
  cache:check          Проверить Redis PING
  cache:put            --key=... --value=... [--ttl=300]
  cache:get            --key=...
  cache:delete         --key=...
  queue:push           --type=runtime.diagnostics|storage.probe [--queue=default] [--payload-file=...]
  queue:work           [--once] или --max-jobs=N / --max-seconds=N [--queue=default]
  queue:status         --id=UUID
  queue:failed         [--queue=default] [--limit=50]
  queue:retry          --id=UUID
  queue:prune          [--queue=default] [--days=7] [--limit=500]
  scheduler:add        --name=... --cron='*/5 * * * *' --type=runtime.diagnostics [--run-now]
  scheduler:list       Просмотреть задания PostgreSQL
  scheduler:run        Планировать due jobs и отправлять outbox в выбранную очередь
  scheduler:outbox     Ожидающие доставки и retry [--limit=50]
  scheduler:enable     --name=...
  scheduler:disable    --name=...
  storage:check        Реальная проверка write/read/delete
  storage:put          --key=... --file=/path/to/local/file
  storage:get          --key=... --output=/path/to/new/file
  storage:exists       --key=...
  storage:delete       --key=...
  health:live          Проверка liveness, не зависит от БД и Redis
  health:ready         Проверка runtime, installation, PostgreSQL, Redis, queue, scheduler, storage
  doctor:deep          Глубокие проверки инфраструктуры, включая storage read/write/delete
  system:report        Системный отчёт без секретов [--deep]
  metrics:render       Экспорт накопленных Prometheus-метрик (CLI)
  openapi:lint         Проверка YAML/OpenAPI при наличии symfony/yaml
  queue:stats          Счётчики реально сохранённых jobs [--queue=default]
  scheduler:stats      PostgreSQL task/outbox counters
  security:prune       Выборка кандидатов на очистку [--days=30] [--limit=500]
  security:prune --apply   Выполнить ограниченную очистку; audit_log неизменен

Нереализованные инфраструктурные команды возвращают ошибку.
TEXT
        );
        fwrite(STDOUT, "\n");
        return 0;
    }

    /** Real deployment gate; does not turn unavailable dependencies into a successful status. */
    private function releaseCheck(array $argv): int
    {
        foreach (array_slice($argv, 2) as $option) {
            if (!in_array($option, ['--strict', '--json'], true)) {
                fwrite(STDERR, "Usage: cajeer release:check [--strict] [--json]\n");
                return 2;
            }
        }
        $report = (new DeploymentVerifier($this->app))->verify(in_array('--strict', $argv, true));
        if (in_array('--json', $argv, true)) {
            fwrite(STDOUT, json_encode(JsonLogger::redact($report), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
        } else {
            foreach ($report['checks'] as $item) {
                fwrite(STDOUT, sprintf("[%s] %s%s\n", $item['ok'] ? 'OK' : 'FAIL', $item['name'], $item['ok'] ? '' : ': ' . $item['detail']));
            }
            fwrite(STDOUT, $report['ok'] ? "RELEASE CHECK PASSED\n" : "RELEASE CHECK FAILED\n");
        }
        return $report['ok'] ? 0 : 1;
    }

    private function version(): int
    {
        fwrite(STDOUT, $this->app->version() . "\n");
        return 0;
    }

    private function about(): int
    {
        fwrite(STDOUT, sprintf("%s %s\nPHP %s (%s)\nEnvironment: %s\n", $this->app->name(), $this->app->version(), PHP_VERSION, PHP_SAPI, (string) $this->app->config()->get('app.env', 'production')));
        return 0;
    }

    private function getConfig(string $key): int
    {
        if ($key === '') {
            fwrite(STDERR, "Usage: cajeer config:get <section.key>\n");
            return 2;
        }
        $parts = explode('.', $key);
        foreach ($parts as $part) {
            if (JsonLogger::sensitive($part)) {
                fwrite(STDERR, "Access to sensitive configuration is denied.\n");
                return 2;
            }
        }
        if (!$this->app->config()->has($key)) {
            fwrite(STDERR, "Configuration key not found.\n");
            return 2;
        }
        $value = JsonLogger::redact($this->app->config()->get($key));
        fwrite(STDOUT, json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        return 0;
    }

    private function doctor(bool $json): int
    {
        $result = $this->app->container()->get(RuntimeDiagnostics::class)->run();
        if ($json) {
            fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
        } else {
            foreach ($result['checks'] as $check) {
                fwrite(STDOUT, sprintf("[%s] %s — %s\n", $check['ok'] ? 'OK' : 'FAIL', $check['name'], $check['detail']));
            }
            fwrite(STDOUT, $result['ok'] ? "Runtime ready (DB, Redis and API connections not tested).\n" : "Runtime is NOT ready.\n");
        }
        return $result['ok'] ? 0 : 1;
    }

    private function selfTest(): int
    {
        $checks = [
            'version' => $this->app->version() !== '',
            'application_name' => $this->app->name() !== '',
            'config' => is_array($this->app->config()->get('app')),
            'container_instances' => $this->app->container()->get(Application::class) === $this->app,
            'container_singletons' => $this->app->container()->get(JsonLogger::class) === $this->app->container()->get(JsonLogger::class),
            'services' => $this->app->container()->get(ServiceContainer::class) === $this->app->container(),
        ];
        foreach ($checks as $name => $ok) {
            fwrite(STDOUT, sprintf("[%s] %s\n", $ok ? 'OK' : 'FAIL', $name));
        }
        return in_array(false, $checks, true) ? 1 : 0;
    }

    private function installCheck(bool $json, bool $database): int
    {
        $installer = new InstallService($this->app->basePath());
        $result = $installer->preflight();
        if ($database) {
            $db = $installer->databasePreflight();
            $result['database']=$db;
            $result['checks'][]=['name'=>'PostgreSQL connection, privileges and migration dry-run','ok'=>$db['ok']];
            $result['ok']=$result['ok'] && $db['ok'];
        }
        $text = implode("\n", array_map(static fn (array $c): string => sprintf('[%s] %s', $c['ok'] ? 'OK' : 'FAIL', $c['name']), $result['checks'])) . "\n";
        $this->output($result, $json, $text);
        return $result['ok'] ? 0 : 1;
    }

    private function installStatus(bool $json, bool $database): int
    {
        $installer=new InstallService($this->app->basePath());
        if ($database) {
            $result=$installer->inspect();
            $this->output($result,$json,'Installation state: '.$result['status']."\n");
            return $result['ok']?0:1;
        }
        $result = $installer->state()->status();
        $this->output($result, $json, $result['installed'] ? "Installed (local marker).\n" : "Not installed (local marker missing; database state not verified).\n");
        return 0;
    }

    private function installRecover(): int
    {
        $result = (new InstallService($this->app->basePath()))->recover();
        fwrite(STDOUT, "Installation marker verified/recovered. Installed at: " . $result['installed_at'] . "\n");
        return 0;
    }

    private function webInstallToken(): int
    {
        $token = (new InstallService($this->app->basePath()))->state()->issueWebToken();
        fwrite(STDOUT, "Web installation token (shown once; store securely):\n" . $token . "\n");
        return 0;
    }

    private function databaseCheck(bool $json): int
    {
        $result = $this->app->container()->get(DatabaseManager::class)->ping();
        $this->output($result, $json, sprintf("Database connection OK (%s %s).\n", $result['driver'], $result['version']));
        return 0;
    }

    private function migrate(array $argv): int
    {
        foreach (array_slice($argv, 2) as $argument) {
            if (!in_array($argument, ['--dry-run', '--json'], true)) {
                fwrite(STDERR, "Usage: cajeer migrate [--dry-run] [--json]\n");
                return 2;
            }
        }
        $json = in_array('--json', $argv, true);
        $dryRun = in_array('--dry-run', $argv, true);
        $runner = $this->app->container()->get(MigrationRunner::class);
        if (!$dryRun) {
            $plan=$runner->run(true);
            if ($plan['pending']!==[]) {
                $installed=(new \Cajeer\Servers\Installer\InstallState($this->app->basePath()))->isInstalled();
                $pdo=$this->app->container()->get(DatabaseManager::class)->connection();
                $table=$pdo->query("SELECT to_regclass('cajeer_installation')")->fetchColumn();
                $installed=$installed || (!in_array($table,[null,false],true) && (int)$pdo->query('SELECT count(*) FROM cajeer_installation')->fetchColumn()>0);
                if ($installed) { fwrite(STDERR, "Installed database has pending migrations; use offline upgrade:apply.\n"); return 1; }
            }
            $result=$runner->run(false);
        } else $result=$runner->run(true);
        $message = $dryRun
            ? 'Pending migrations (dry-run): ' . (implode(', ', $result['pending']) ?: 'none') . "\n"
            : 'Applied migrations: ' . (implode(', ', $result['applied']) ?: 'none') . "\n";
        $this->output($result, $json, $message);
        return 0;
    }

    private function migrationStatus(bool $json): int
    {
        $rows = $this->app->container()->get(MigrationRunner::class)->status();
        $text = '';
        foreach ($rows as $row) {
            $text .= sprintf("%-10s %s\n", strtoupper($row['status']), $row['version']);
        }
        $this->output(['migrations' => $rows], $json, $text !== '' ? $text : "No migrations found.\n");
        return array_intersect(['modified', 'missing', 'out_of_order'], array_column($rows, 'status')) !== [] ? 1 : 0;
    }

    private function migrationPending(bool $json): int
    {
        $result = $this->app->container()->get(MigrationRunner::class)->validate();
        if (!$result['valid']) {
            fwrite(STDERR, "Migration history is inconsistent; run migrate:validate.\n");
            return 1;
        }
        $names = array_values(array_map(static fn (array $row): string => $row['version'], array_filter(
            $result['rows'], static fn (array $row): bool => $row['status'] === 'pending',
        )));
        $this->output(['pending' => $names], $json, $names === [] ? "No pending migrations.\n" : implode("\n", $names) . "\n");
        return 0;
    }

    private function migrationValidate(bool $json): int
    {
        $result = $this->app->container()->get(MigrationRunner::class)->validate();
        $this->output($result, $json, $result['valid'] ? "Migration history valid.\n" : "Migration checksum/history mismatch.\n");
        return $result['valid'] ? 0 : 1;
    }

    private function output(array $result, bool $json, string $human): void
    {
        fwrite(STDOUT, $json ? json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n" : $human);
    }

    private function unavailable(string $command): int
    {
        fwrite(STDERR, sprintf("Command '%s' is unavailable in this release. No operation was performed.\n", $command));
        return 3;
    }

    private function unknown(string $command): int
    {
        fwrite(STDERR, sprintf("Unknown command '%s'. Run 'php bin/cajeer help'.\n", $command));
        return 2;
    }
}
