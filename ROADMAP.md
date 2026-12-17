# Roadmap CajeerServers

Roadmap основан на SemVer, LTS и security-release модели. Приоритет — сначала стабильное ядро, затем интеграции, автоматизация и экосистема расширений.

## 0.1.0 — Foundation / Skeleton

Цель: зафиксировать структуру, технические контракты и базовые доменные модели.

- [x] Начальная структура репозитория.
- [x] README, ROADMAP, SECURITY, CONTRIBUTING, CHANGELOG.
- [x] PHP 8.4+ backend skeleton.
- [x] PHP 8.5 compatibility target.
- [x] Nginx example config.
- [x] Apache optional example.
- [x] Composer package skeleton.
- [x] Nuxt/Vue admin skeleton.
- [x] OpenAPI 3.1.1 skeleton.
- [x] PostgreSQL migration skeleton.
- [x] MySQL/MariaDB compatibility migration skeleton.
- [x] Extension manifest examples.
- [x] CLI `cajeer` command shell.

## 0.1.1 — Application Bootstrap & Runtime (выполнено)

- [x] Единый bootstrap, загрузка .env, ConfigRepository, DI container.
- [x] Application lifecycle и обработка ошибок HTTP/CLI.
- [x] Рабочие CLI диагностика, self-test, коды ошибок.
- [x] Runtime logging, native smoke tests, GitHub CI.
- [ ] Composer lockfile (сгенерировать в сетевой среде с Composer 2 и проверить).

## 0.1.2 — HTTP Kernel & REST API (выполнено)

- [x] Рабочий HTTP Kernel, group routes, GET/POST/PUT/PATCH/DELETE, HEAD/OPTIONS, path parameters, 404/405.
- [x] Symfony HttpFoundation request/response integration при установленном Composer; native runtime fallback для диагностики.
- [x] Middleware: body-size, Accept, security headers, access logging, request ID.
- [x] Bounded JSON parsing, per-route validation, 400/406/413/415/422; problem+json errors.
- [x] Реальные публичные `/api/v1/health` и `/api/v1/system` без имитации управления инфраструктурой.
- [x] HTTP native smoke suite, PHPUnit feature tests, актуализирован OpenAPI.
- [ ] Composer lockfile / network integration tests in deployment environment.

**Не входят в 0.1.2:** authentication/RBAC, state-changing API, real PostgreSQL/Redis/Proxmox/VMmanager/collectors.

## 0.1.3 — Database & Migration Engine (реализовано)

- [x] PostgreSQL PDO connection factory с TLS-настройками и защитой DSN.
- [x] DatabaseManager: транзакции, вложенные savepoints, retry serialization/deadlock.
- [x] Реальный SQL migration runner: advisory lock, atomic DDL, SHA-256 checksum, migration journal.
- [x] CLI `database:check`, `migrate`, `migrate:status`, `migrate:pending`, `migrate:validate`, `--dry-run`.
- [x] PostgreSQL role/permission pivots и индексы через `0002_rbac_relations.sql`.
- [x] Native database smoke-test; отдельный сценарий PostgreSQL integration test.
- [ ] Реальный PostgreSQL 17/18 integration run в CI / deployment environment.
- [ ] MySQL/MariaDB migration parity (отложена; мигратор не разрешает применять неполную схему).

**Не входят в 0.1.3:** installer, auth, RBAC middleware, открытие state-changing API, inventory CRUD, очередь и collectors.

## 0.1.4 — Installer & Initial Setup (реализовано)

- [x] Настоящий CLI installer, preflight PHP/DB, конфигурация, APP_KEY, секреты из файлов.
- [x] Web Installer `/install`: out-of-band setup token, session CSRF, TLS / local-only HTTP.
- [x] Выполнение миграций и создание первого администратора (Argon2id) с ролью и записью аудита.
- [x] PostgreSQL singleton installation state, атомарный локальный marker и `install:recover`.
- [x] Smoke tests и отдельный сценарий реальной PostgreSQL integration проверки.
- [ ] Запуск integration test на PostgreSQL 17/18 в CI/CD; в среде разработки 0.1.4 отсутствует pdo_pgsql.

## 0.1.5 — Authentication & API Tokens (реализовано)

- [x] Реальный вход/выход, PostgreSQL sessions, Argon2id, проверка активности пользователя.
- [x] Безопасная смена пароля: отзыв всех сессий и bearer-токенов.
- [x] API token issuing, SHA-256 storage, expiry, revocation и read-only scopes.
- [x] Session-only protected mutations с CSRF и same-origin guard.
- [x] Login throttling и audit событий аутентификации.
- [x] Native auth smoke-тесты и отдельный PostgreSQL integration test.
- [ ] Подтверждение PostgreSQL 17/18 и composer-backed E2E в CI/deployment environment.

## 0.1.6 — RBAC, Security Middleware & Audit (реализовано)

- [x] PostgreSQL RBAC, реальные проверки users/roles/permissions, защита от эскалации и потери последнего администратора.
- [x] TOTP 2FA, encrypted secrets, recovery codes, блокировка повторного counter.
- [x] Session-only + CSRF + Same-Origin для привилегированных операций; API tokens read-only.
- [x] Login IP limiter, MFA и webhook rate limiting, Security Headers/HSTS.
- [x] Подписанные webhook events, timestamp/HMAC/replay-check, durable inbox без исполнения.
- [x] Append-only PostgreSQL audit log с разрешёнными полями метаданных.
- [x] Native security smoke, документация, OpenAPI 3.1.1 и отдельный PostgreSQL integration test.
- [ ] Реальный прогон PostgreSQL 17/18 integration test и production TLS verification в CI — не выполнялся в текущей среде.

## 0.1.7 — Cache, Queue, Scheduler & Storage (реализовано, требует реальной интеграционной проверки)

- [x] Redis RESP2 client без обязательного ext-redis, ACL/TLS, namespace и TTL cache.
- [x] Redis Lua queue и PostgreSQL SKIP LOCKED queue: persistent status/result, lease fencing, retries, DLQ, redrive, cleanup по сроку хранения.
- [x] Worker с конкретными разрешёнными обработчиками runtime.diagnostics, storage.probe, queue.prune; никаких произвольных команд.
- [x] PostgreSQL scheduler с timezone-aware cron, SKIP LOCKED и transactional outbox; idempotent job IDs при восстановлении отправки.
- [x] Local storage: atomic write, защита от traversal/symlinks, ограничение объектов; S3 HTTPS + AWS SigV4 GET/PUT/HEAD/DELETE.
- [x] Реальные CLI-команды, migration `0006_queue_scheduler.sql`, автономные smoke-тесты и проверка S3 SigV4 через HTTP fixture.
- [ ] Подтвердить очередь и scheduler на PostgreSQL 17/18 и Redis server в CI; интеграционные тесты доступны отдельно.
- [ ] Политика retention для security rate limits и webhook inbox (отдельное обслуживание; 0.1.8).
- [ ] RabbitMQ driver и multipart/streaming S3 для больших объектов — отложены.

## 0.1.8 — Observability & Operational CLI (реализовано, требуется проверка на внешних сервисах)

- [x] Liveness и readiness с реальными проверками PostgreSQL, Redis, queue, scheduler, storage.
- [x] Prometheus metrics с ограниченными метками, HTTP histogram, queue outcomes, dependency gauges.
- [x] Opt-in OpenTelemetry spans для HTTP и фоновых worker jobs.
- [x] CLI health:live/ready, doctor:deep, system:report, queue:stats, scheduler:stats, metrics:render, openapi:lint.
- [x] Bounded cleanup security rate limits/login attempts/webhook inbox/sessions с dry-run, без удаления audit_log.
- [x] Примеры внешних Prometheus alert rules, документированные параметры production и native smoke.
- [ ] Подтвердить PostgreSQL 17/18, Redis, внешний S3/OTLP collector, production reverse-proxy/TLS в CI.
- [ ] Встроенный notification dispatcher и долгосрочное распределённое time-series хранилище — отдельные релизы, в 0.1.8 не заявлены.

## 0.1.9 — Admin UI & End-to-End Integration (реализован код, внешняя интеграция ожидает подтверждения)

- [x] Реальные Nuxt-страницы для входа, 2FA, users/roles, sessions/tokens, audit, diagnostics, jobs, scheduler.
- [x] Защищённые session-only Admin API с RBAC, CSRF и новым набором permissions.
- [x] Постановка allowlisted диагностических задач и сохранение результатов в очереди; без shell execution.
- [x] Nginx reverse proxy same-origin для Nuxt SSR и PHP-FPM, эксплуатационная документация.
- [x] Native smoke и готовый PostgreSQL/Playwright integration/E2E suite.
- [ ] Выполнить реальные PostgreSQL/Redis + Nuxt build + Playwright browser E2E в CI/staging (нельзя считать выполненными без сервиса).
- [ ] Подтвердить полную последовательность install → auth → scheduler → worker → job result → audit на staging.
- [ ] Зафиксировать `admin/package-lock.json` и `composer.lock` после проверки реальной установки зависимостей.

## 0.2.0 — Production-oriented Core (исполняемый код, внешняя проверка обязательна)

Цель: убрать ложноположительные результаты release-проверок, зафиксировать единый SemVer,
сделать воспроизводимую матрицу smoke/integration/E2E и эксплуатационную проверку живого deployment.

- [x] Единая версия в VERSION, release.json, Nuxt package и двух OpenAPI 3.1.1 файлах.
- [x] Исполняемая проверка `release:check` и `release:check --strict --json`:
      конфигурация, права `.env`, DB/version/migrations, состояние установки, Redis,
      queue/scheduler/storage, TLS-политики, vendor, Nuxt SSR build и lockfiles.
- [x] `scripts/verify-release.php`: PHP lint, все native smoke, Nuxt static;
      строгий режим запускает PostgreSQL/Redis integration, PHPUnit, Nuxt build и Playwright E2E.
- [x] `scripts/smoke-http.php`: реальные HTTP проверки liveness/readiness, 401/404,
      security headers, отсутствие выдачи cookie гостям и обязательный TLS удалённого сайта.
- [x] Исправлена устаревшая PostgreSQL integration rollback-проба после миграции 0007.
- [x] Выделен отдельный пустой PostgreSQL database для destructive installer integration.
- [x] GitHub CI stages для PHP 8.4/8.5, зависимостей Nuxt и disposable PostgreSQL/Redis integration.
- [x] Маркер установки фиксирует версию из VERSION; старые уже установленные marker не переписываются.
- [ ] **Гейт к публичному production:** сгенерировать и зафиксировать настоящие composer.lock и admin/package-lock.json.
- [ ] **Гейт к публичному production:** выполнить Composer-install, Nuxt build/typecheck, PHPunit,
      PostgreSQL 17/18 + Redis integration и Playwright E2E на отдельном staging.
- [ ] **Гейт к публичному production:** проверить Nginx, TLS, disaster recovery, доступность сервисов и
      `php bin/cajeer release:check --strict` + remote HTTP smoke.

Исполняемая реализация и локальные smoke не означают подтверждённый production rollout.
Код внешних коннекторов, inventory и автоматизации остаётся за следующими версиями.
См. `docs/Production-Core.md`.

## 0.2.1 — Core Stabilization & Inventory Readiness (исполняемые проверки)

- [x] Read-only `inventory:preflight`: реальная проверка текущей PostgreSQL Inventory-схемы и данных, безопасные агрегированные результаты без IP/имен/атрибутов.
- [x] `0008_inventory_readiness.sql`: восемь `NOT VALID` ограничений и четыре индекса **без изменений legacy записей**; новые изменения должны быть корректны.
- [x] `inventory:constraints --apply`: явная и идемпотентная PostgreSQL VALIDATE CONSTRAINT после исправления legacy записей.
- [x] Strict release-gate требует применённую миграцию 0008 и валидированные ограничения; fail-closed на проблемных данных.
- [x] Отдельный native smoke с PDO-двойником и интеграционный сценарий upgrade на настоящем PostgreSQL 17+ (отдельная тестовая схема).
- [x] Исправлена rollback-проба интеграционного мигратора на 0009; тесты включены в GitHub CI и скрипт релиза.
- [ ] Зафиксировать **настоящие** `composer.lock` и `admin/package-lock.json` после сборки с сетью.
- [ ] Выполнить PostgreSQL/Redis integration, Nuxt build/Typecheck, PHPUnit и Playwright E2E на стенде; локально они пока не подтверждены.
- [ ] Подтвердить backup/restore, Nginx/TLS и строгий release-gate перед производственным развёртыванием.

Этот этап не включает Inventory CRUD, workspace, IPAM или управление внешней инфраструктурой. См. `docs/Inventory-Readiness.md`.

## 0.2.2 — Organizations, Workspaces & Ownership (код реализован)

- [x] PostgreSQL organizations/workspaces/workspace_members с изоляцией и переназначением существующих asset UUID.
- [x] PHP сервис с реальными транзакциями create/read/update, owner roles, membership, last-owner protection.
- [x] Scoped read существующих Inventory-объектов, assignment и перенос внутри организации, аудит и trigger.
- [x] REST API, RBAC + CSRF, Nuxt workspace UI и OpenAPI 3.1.1.
- [x] Native smoke и отдельный PostgreSQL integration test.
- [ ] Подтверждение реального PostgreSQL 17/18, Composer/npm lock, Nuxt build и Playwright E2E в release окружении.

## 0.2.3 — Inventory Assets & CRUD Engine (рабочая реализация)

- [x] PostgreSQL-backed CRUD для ручных инфраструктурных ресурсов, фильтрация и пагинация.
- [x] Global RBAC + workspace isolation; чтение для members, изменения для owner/manager с CSRF.
- [x] Конкурентная защита ETag/If-Match и версия под SQL-триггером для всех источников изменений.
- [x] Soft-delete/restore, транзакционный аудит, ограничение ввода и защита source от подмены.
- [x] Nuxt Inventory Admin UI, OpenAPI 3.1.1, новая миграция 0010.
- [x] Локальные native smoke; подготовлен isolated PostgreSQL CRUD integration test.
- [ ] Подтвердить PostgreSQL 17/18, Nuxt build и Playwright E2E в CI/staging на реальных сервисах.
- [ ] Получить настоящие `composer.lock` / `admin/package-lock.json` из доверенных регистров.


## 0.3.0 — Inventory / CMDB

Цель: единая модель инфраструктуры.

- [ ] Organizations / workspaces.
- [ ] Servers.
- [ ] Nodes.
- [ ] Clusters.
- [ ] Virtual machines.
- [ ] Containers.
- [ ] Routers.
- [ ] Workstations.
- [ ] Operating systems.
- [ ] IP addresses.
- [ ] Networks.
- [ ] Tags and groups.
- [ ] Owners and environments.
- [ ] Credential bindings.
- [ ] Inventory import/export.
- [ ] Inventory history.

## 0.4.0 — Credentials Vault

Цель: безопасное хранение данных доступа к внешним системам.

- [ ] Encrypted credentials storage.
- [ ] API tokens vault.
- [ ] SSH key storage optional.
- [ ] SNMP community storage.
- [ ] WinRM/PowerShell credential profiles.
- [ ] Per-connector credentials.
- [ ] Credential rotation metadata.
- [ ] Secret access audit.
- [ ] Backup/export with encryption.
- [ ] Optional integration points for external vaults.

## 0.5.0 — Connector Framework

Цель: расширяемая connector-based архитектура.

- [x] Connector manifest schema.
- [x] Connector permissions.
- [x] Connector health checks.
- [x] Connector capabilities.
- [x] Connector SDK for PHP.
- [x] Connector SDK for TypeScript clients.
- [x] Connection test flow.
- [x] API polling handler.
- [x] Webhook handler.
- [x] Event handler.
- [x] Action handler.
- [x] Sync handler.
- [x] Connector registry.
- [x] Signed connector payloads.

- [ ] Release gate: реальные PostgreSQL 17/18, Redis, SNMP/SSH, Nuxt/Playwright, dependency locks и проверенный recovery на staging.

## 0.6.0 — Data Collection Layer

Цель: гибкий сбор данных без превращения проекта в ОС.

- [ ] Custom scripts registry.
- [ ] Script templates.
- [ ] Script output parsers.
- [ ] Script permission model.
- [ ] Signed scripts.
- [ ] Script execution history.
- [ ] Dry-run mode.
- [ ] Collector registry.
- [ ] Exporter support.
- [ ] Webhook ingestion.
- [ ] Scheduled collection.
- [ ] Event ingestion.
- [ ] Metrics scraping.
- [ ] Manual import.

## 0.7.0 — Proxmox Integration

Цель: первая основная интеграция виртуализации.

- [x] Proxmox connection profile.
- [x] Proxmox API token auth.
- [x] Cluster discovery.
- [x] Node discovery.
- [x] VM discovery.
- [x] LXC discovery.
- [x] Storage discovery.
- [x] Network discovery.
- [x] Task history import.
- [x] Safe action dispatcher: start/stop/reboot.
- [x] Snapshot metadata and safe snapshot actions (0.6.7).
- [x] Native console hand-off (0.6.7).
- [x] Proxmox Backup Server read-only inventory and jobs (0.6.8).
- [x] Dedicated Proxmox/PBS Admin UI and critical isolated browser E2E scenario (0.6.9).
- [x] Correct action reconciliation, bounded unknown-task recovery, terminal-state consistency and PBS budget fairness (0.7.0).
- [x] Executable expected-resource PVE/PBS live acceptance and strict release integration (0.7.0).
- [ ] Full strict gate against isolated deployment and real PVE/PBS lab; stable channel promotion only after evidence.

## 0.8.0 — VMmanager Integration

Цель: поддержка VMmanager как второго основного источника инфраструктурных данных.

- [ ] VMmanager connection profile.
- [ ] API auth.
- [ ] Servers import.
- [ ] VM import.
- [ ] IP import.
- [ ] Templates metadata.
- [ ] Task import.
- [ ] Safe action dispatcher.
- [ ] Sync status dashboard.

## 0.9.0 — OS / Network Connectors Stable

Цель: проверенная интеграция Linux, Windows и сетевых устройств. [Реализация и условия приёмки](docs/OS-Network-Connectors-Stable-0.9.0.md).

- [x] Debian/Ubuntu SSH discovery и метрики, корректное EOF.
- [x] Windows WinRM discovery, CIM-метрики, Event Log, WSMan correlation.
- [x] SNMPv3 inventory, расширенная discovery и topology, контроль стабильности таблиц.
- [x] RouterOS 7 REST, метрики, маршруты и firewall metadata, проверка целостности нативного config export.
- [x] Syslog/system events, Workspace topology/IPAM и OS / Network Admin UI из 0.8.x сохранены.
- [x] Исполняемый live-acceptance CLI, transport regressions, Windows native CI; строгий release gate требует реальные устройства.
- [ ] Подтверждённый оператором live acceptance всех провайдеров, полный staging/browser и PostgreSQL. Канал остаётся development до прохождения.

## 1.0.0 — Stable Core Release

Цель: первый стабильный релиз для production self-hosted установки. [Исполняемый процесс и условия выпуска](docs/Stable-Core-Release-1.0.0.md).

- [x] Web/CLI installer, PostgreSQL migrations, backup/restore, audit, diagnostics, Dashboard и OpenAPI уже реализованы; 64 миграции сохранены.
- [x] Исправления runtime storage isolation, maintenance drain, точный offline upgrade 0.9.9 → 1.0.0 и production deployment gate.
- [x] Portable output, sealed archive, безопасная установка отдельного релиза, строгая приёмка и подписанная публикация stable distribution.
- [ ] Разрешить и зафиксировать настоящие Composer/Admin lockfiles; выполнить полноценную сборку, audits и CI matrix PHP/PG/Windows.
- [ ] Пройти PostgreSQL/Redis, весь browser E2E, live acceptance всех провайдеров, полный capacity benchmark, 24h workload и 72h HTTP soak на точном кандидате.
- [ ] Подтвердить security review, DR drill, production alerting и compatibility; подписать фактическое approval, опубликовать неизменённый архив в stable distribution/GitHub Releases.

Исходный канал `development` не является заявлением о пройденной production-сертификации. До закрытия обязательных пунктов стабильный артефакт не выпускается.

## 1.1.x — Automation

- [ ] Action Dispatcher.
- [ ] Approval workflows.
- [ ] Dangerous action confirmation.
- [ ] Maintenance windows.
- [ ] Idempotency keys.
- [ ] Retries and cancellation.
- [ ] Rollback hooks.
- [ ] Long-running task progress.
- [ ] Task dependencies.
- [ ] Locks.

## 1.2.x — Realtime / Console Layer

- [ ] WebSocket/SSE event stream.
- [ ] Live task progress.
- [ ] Live logs.
- [ ] Live metrics.
- [ ] Web SSH terminal optional.
- [ ] VNC/noVNC placeholder.
- [ ] RDP gateway design draft.
- [ ] Session audit references.

## 1.3.x — Extension Ecosystem

- [ ] Signed modules.
- [ ] Signed plugins.
- [ ] Signed themes.
- [ ] Manifest validation.
- [ ] Compatibility constraints.
- [ ] Permission review.
- [ ] GitHub Registry integration.
- [ ] Extension update channel.
- [ ] Sandbox policies.

## 1.4.x — Enterprise Identity

- [ ] OAuth2/OIDC.
- [ ] LDAP/Active Directory.
- [ ] SAML optional.
- [ ] WebAuthn / Passkeys.
- [ ] Session trust.
- [ ] Device/session management.
- [ ] MFA policies.

## 1.5.x — Backup / DR

- [ ] PostgreSQL backup profiles.
- [ ] S3 backup target.
- [ ] Config backup.
- [ ] Encrypted secrets backup.
- [ ] Restore testing command.
- [ ] Retention policies.
- [ ] PBS backup/restore orchestration (read-only inventory shipped in 0.6.8).
- [ ] Disaster recovery guide.

## LTS Policy

- Первый LTS-кандидат: после стабилизации ветки 1.x.
- Security-релизы: отдельные patch-релизы с changelog и advisory.
- Breaking changes: только major-релизы.
- OpenAPI contract: versioned endpoints `/api/v1`.




### 0.2.4 — Network Inventory & IPAM

- [x] Реальные подсети IPv4/IPv6 (CIDR), интерфейсы (MAC), резервации и назначения IP (INET) с проверками PostgreSQL и workspace.
- [x] 17 REST-операций с session-only auth, RBAC, CSRF, ETag/If-Match и аудитом.
- [x] Nuxt `/ipam` с работающими формами и обработкой конфликтов.
- [x] Native smoke / PostgreSQL integration сценарии, GitHub Actions, OpenAPI 3.1.1 и GitHub Docs.
- [ ] Подтверждённый PostgreSQL 17/18 E2E на целевой платформе (требует запуска CI и инфраструктуры).

Этап 0.2.5 реализован; 0.2.6 развивает CMDB тегами, группами и поиском.

### 0.2.5 — Infrastructure Relationships & Topology

- [x] Типизированные PostgreSQL-отношения между существующими Inventory asset с FK, аудитом и ETag.
- [x] Проверка принадлежности workspace и допустимых пар типов, защита от циклов и повторных структурных родителей.
- [x] Препятствие soft-delete, retype и переносу assets с активными связями.
- [x] Workspace-scoped REST CRUD и read-only topology из действительных данных Inventory/IPAM.
- [x] Nuxt `/topology`, GitHub Docs и автоматизированные native / PostgreSQL test suites.
- [ ] Полный PostgreSQL 17/18 integration, Nuxt production build и browser E2E на целевом стенде.

Следующая версия: **0.2.6 — Tags, Groups, Search & Filtering**.

### 0.2.6 — Tags, Groups, Search & Filtering (реализовано локально)

- [x] Workspace-scoped PostgreSQL taxonomy, group membership, audit and optimistic edits.
- [x] Backfill of legacy tags and PostgreSQL trigger synchronization.
- [x] Search by name, external ID, IP and owner/environment/tag/group filters.
- [x] Catalog and Inventory Nuxt pages, OpenAPI 3.1.1, smoke and PostgreSQL integration test sources.
- [ ] Full PostgreSQL 17/18 integration and Nuxt browser E2E on a real deployment.
- [ ] Reproducible Composer/npm lockfiles, production release gate.

**Следующий этап: 0.2.7 — Inventory History, Provenance & Reconciliation.**

### 0.2.8 — Inventory Import / Export & Credential Bindings (реализация)

- [x] Реальные CSV/JSON preview, import batch, queue worker, progress/result journal.
- [x] Идемпотентное reconciliation через 0.2.7 HistoryService.
- [x] Ограниченный workspace export с редактированием формул CSV и исключением секретов.
- [x] Workspace-scoped credential references для существующих записей, без реализации Vault.
- [x] REST API, RBAC/CSRF, Nuxt UI, миграция 0015, тестовые сценарии и OpenAPI.
- [ ] Подтверждение PostgreSQL integration, Nuxt build, browser E2E и строгого production release gate на реальном стенде.

**Следующий этап: 0.2.9 — Complete Inventory Admin UI & End-to-End Integration.**


### 0.2.9 — Complete Inventory Admin UI & E2E (реализована UI-интеграция)

- [x] Карточка Inventory asset с реальными read/update/delete/restore через RBAC, workspace и ETag.
- [x] Данные IPAM, Relationships, History и credential references в карточке (без чтения секретов).
- [x] Deep-link workspace и asset из Inventory в History, IPAM, Topology, Catalog и Transfer.
- [x] Повторный HTTP submit import сохраняет Idempotency-Key; progress обновляется только для активных задач.
- [x] Browser staging сценарии на реальном backend, включая POST с потерянным ответом после commit.
- [x] GitHub Actions workflow для запуска staging E2E с отдельным подтверждением среды.
- [x] Исполняемый нативный контракт URL-навигации и проверки release.
- [ ] Реальный Nuxt `npm ci`, typecheck, production build, PostgreSQL integration и Playwright E2E на disposable стенде.
- [ ] Lock-файлы Composer/npm, полный strict release-gate.

**Следующий этап: 0.3.0 — Inventory / CMDB Stable Integration.**

### 0.3.0 — Inventory / CMDB Stable Integration (выполнена кодовая интеграция)

- [x] Read-only SQL integrity scan Inventory, IPAM, Topology, Tags/Groups, History, Import и credential bindings.
- [x] CLI и сессионный Admin API с RBAC; интеграция диагностики в Nuxt Dashboard.
- [x] Коммит идентификатора import job до публикации в queue, устойчивый повтор dispatch.
- [x] Native smoke tests, GitHub Docs, OpenAPI 3.1.1, release metadata.
- [ ] Подтверждённые PostgreSQL 17/18, Redis integration, Nuxt production build и browser E2E на изолированном стенде.
- [ ] Действительные `composer.lock` и `admin/package-lock.json` и успешный strict production gate.

**Следующий этап: 0.4.0 — Credentials Vault.**

### 0.3.1 — Vault Cryptography & Master Key Management
Реализован отдельный корневой ключ, envelope encryption, verifier в PostgreSQL, CLI и native/Pg tests. Создание, ротация и UI credentials запланированы на 0.3.2–0.3.9.


### 0.3.2 — Encrypted Credentials CRUD (реализовано)

- [x] PostgreSQL encrypted create/list/show/update/replace/archive на отдельном `VAULT_MASTER_KEY`.
- [x] Отдельные `vault.credentials.read/create/update/delete`, session + CSRF + owner/manager workspace.
- [x] Секреты принимаются только для создания или замены, не возвращаются в HTTP, metadata, audit и Inventory API.
- [x] Оптимистичная блокировка `If-Match`, ETag, version+1, безопасный запрет архивации при Inventory bindings.
- [x] Миграция `0018_encrypted_credentials_crud.sql`; legacy ciphertext не преобразуется и не привязывается без отдельной безопасной процедуры миграции.
- [x] Native тесты и тест PostgreSQL (требует запуска на отдельном PostgreSQL 17/18 стенде).
- [ ] Проверка PostgreSQL integration, Nuxt build и end-to-end на изолированной инфраструктуре.

**Следующий этап: 0.3.3 — Credential Profiles & Validation.**

### 0.3.3 — Credential Profiles & Validation (код реализован)

- [x] Девять исполняемых профилей с server-side validation, отказами 422 и generic error messages без секретов.
- [x] Структурированные SSH / WinRM / Proxmox / VMmanager / SNMP payload полностью шифруются; прежние generic/api_token ciphertext совместимы.
- [x] Реальная интеграция в create и replace-secret с неизменяемыми UUID/workspace/type, ETag, CSRF и RBAC.
- [x] Защищённый `GET /api/v1/vault/profiles`, OpenAPI 3.1.1, документация и smoke-тесты.
- [x] PostgreSQL integration-тест расширен на шифрование и замену каждого профиля; выполнение требуется на изолированной PostgreSQL 17/18 БД.
- [ ] Подтверждение PostgreSQL/CI/production E2E и lock-файлов на целевом стенде.

**Следующий этап: 0.3.4 — Secure Access Control & Secret Consumption.**

### 0.3.4 — Secure Access Control & Secret Consumption (код реализован)

- [x] Отдельный `vault.credentials.use` с deny-by-default RBAC.
- [x] Fresh password + TOTP step-up с DB-based throttling и anti-replay.
- [x] One-use, short-lived grants в PostgreSQL по session / asset / credential / purpose / version.
- [x] `SecretAccessService::consumeForAsset` для trusted server-side adapters; plaintext никогда не выходит через HTTP.
- [x] Проверка активного credential, workspace, привязки и scope перед каждым использованием, транзакционный аудит и cleanup.
- [ ] Проверить реальное выполнение PostgreSQL integration и Nuxt E2E на изолированном CI/staging.

**Следующий этап: 0.3.5 — Credential Versioning & Rotation.**

## 0.3.5 — Credential Versioning & Rotation (реализовано)

- [x] Защищённые версии секретов в PostgreSQL с ручной активацией, отказом от повторной pending-версии и конкурентными ETag-проверками.
- [x] Atomic rewrap DEK для master key (только offline), транзакционный verifier и защита от устаревших процессов на уровне SQL-триггеров.
- [x] Реальные CLI и REST операции; native smoke и изолированный PostgreSQL-тест.
- [ ] PostgreSQL 17/18 integration и аварийный restore-test на целевом окружении до production deployment.

### 0.3.6 — Workspace / Inventory / Connector Bindings (implemented)

- [x] Transactional connector target CRUD in PostgreSQL with workspace isolation, optimistic ETag and audit.
- [x] Typed connector-to-Vault credential binding/lookup, never returning secret bytes.
- [x] Inventory binding purpose validation and DB-level guards for active CJV1 credentials.
- [x] Secure Nuxt connector configuration UI and OpenAPI 3.1.1.
- [x] Native smoke suite and isolated PostgreSQL/Playwright test sources.
- [ ] Production validation on real PostgreSQL 17/18, PHP 8.4/8.5, Nuxt build and browser E2E.

### 0.3.7 — Workspace / Inventory / Connector Bindings (исполнимый runtime)

- [x] Read-only Proxmox API: verified TLS CA, request timeouts, bounded responses, no redirects, no secret leaks.
- [x] Single-use MFA Vault grant for the selected Workspace connector and Inventory credential/asset binding.
- [x] Real inspect/sync endpoints with RBAC, CSRF, ETag and Nuxt workflow.
- [x] Transactional CMDB reconciliation of Proxmox nodes / QEMU VMs / LXC containers with stable identities.
- [x] Native tests and HTTPS loopback integration checks.
- [ ] Real PostgreSQL 17/18 integration, Nuxt production build, Playwright E2E and independent production rollout validation.
- [ ] Runtime drivers for VMmanager, SSH, WinRM, SNMP, custom (0.3.7 implements Proxmox only).

**Next: 0.3.8 — Secret Audit, Redaction & Monitoring.**

### 0.3.8 — Encrypted Backup & Disaster Recovery (implemented CLI scope)

- [x] Streaming PostgreSQL custom archive authenticated encryption, per-file + DB checksums, offline key management.
- [x] Full backup of LocalDisk files and configured recovery keys; byte-for-byte integrity check.
- [x] Explicit operator-only, isolated empty-database restore and new staging targets with one SQL transaction.
- [x] Negative native crypto tests, real PostgreSQL integration test source and CLI help/documentation.
- [ ] PITR/WAL, S3 object backups, multi-node orchestrated recovery, HA failover and retention scheduler (future releases).
- [ ] Confirm real PostgreSQL integration/restore drill in dedicated infrastructure before production promotion.

### 0.3.9 — Credentials Vault Admin UI & E2E (реализован рабочий UI код)

- [x] Nuxt `/vault`: реальные сессионные API-операции над PostgreSQL credentials, девять профилей, workspace/roles, безопасная пагинация.
- [x] CRUD метаданных, disable/enable, write-only replace, stage/activate/cancel rotation и архивирование с server ETag + CSRF.
- [x] Контроль 412 без автоповтора, очистка transient secret values, связи с Inventory и Connector bindings, отсутствие plaintext retrieval.
- [x] Playwright browser-to-API-to-PostgreSQL staging test sources с созданием и удалением синтетических secrets; негативные viewer/RBAC проверки при наличии отдельного viewer аккаунта.
- [x] Native UI contract, static checks, release metadata и инструкция.
- [ ] Nuxt npm ci/typecheck/build, browser E2E и PostgreSQL integration на отдельном staging с настоящим Vault key; строгий release gate без настоящих composer/npm locks не пройден.

### 0.4.0 — Credentials Vault Stable Integration (рабочий код)

- [x] Remote validation of staged Proxmox credential через MFA, реальный HTTPS connector и dual Vault/Inventory binding.
- [x] Реальные короткоживущие PostgreSQL proof records, оптимистические revisions, transactional activation gate и безопасная cleanup.
- [x] `/vault` + `/connectors` управляют процессом без plaintext и с fail-closed RBAC/CSRF.
- [x] Native smoke и сценарий live PostgreSQL MFA → pending decrypt → Proxmox adapter → proof → activation.
- [ ] Подтвердить PostgreSQL integration, реальный Proxmox endpoint, Nuxt build/typecheck и browser E2E на изолированном staging.
- [ ] Добавить lock-файлы, сформированные настоящими Composer/npm dependency resolvers, и выполнить strict release check.

### 0.4.1 — Unified Connector Runtime & Registry (реализовано)

- [x] Исполняемый Registry, DI, типизированные контексты/результаты, проверка capabilities и credential policy.
- [x] Proxmox переведён на общий inspect/sync/validate_rotation/health runtime, сохранены прежние идентификаторы Inventory.
- [x] Общий HTTPS transport с проверкой TLS, CIDR, DNS pinning и лимитами; production fail-closed.
- [x] Admin UI и API отражают реальные зарегистрированные драйверы; native regression и реальный локальный HTTPS fixture.
- [ ] PostgreSQL integration, реальный appliance, Nuxt production build и browser E2E на staging.

### 0.4.2 — Connector Execution & Secure Service Grants (рабочий код)

- [x] Scoped MFA delegation, срок действия, отзыв, версия target/credential, live RBAC и Workspace authorization.
- [x] PostgreSQL atomic run/queue insert, idempotency, fenced worker, retries, cancellation, atomic CMDB result.
- [x] Фиксированные интервалы через Scheduler, REST 202/status/cancel и CLI.
- [x] Native smoke и расширенный PostgreSQL integration scenario с потерей ACK и отзывом во время remote I/O.
- [ ] Live PostgreSQL integration, настоящий Proxmox, production build и browser E2E на staging.
### 0.4.3 — Discovery, Sync & Reconciliation (рабочий код)

- [x] Stable mapping, сохранение UUID при upgrade, preview и generation fencing.
- [x] Полные/частичные snapshots, grace period, безопасные состояния отсутствия.
- [x] Name conflicts, явная привязка ручного asset / отдельное создание, HistoryService и UI.
- [x] PostgreSQL migration 0024, native smoke и live DB integration scenario.
- [ ] Подтвердить live PostgreSQL, настоящий Proxmox, Nuxt build и browser E2E на staging.
### 0.4.4 — HTTP Connector & VMmanager Integration (рабочий код)

- [x] Реальный VMmanager 6 API v3 драйвер, KVM/LXD, token auth и отдельный CA.
- [x] Общий HTTPS transport, keyset pagination, проверка malformed/truncated responses, стабильные identities и безопасные ошибки.
- [x] Registry, Reconciliation, Vault rotation, фоновые service grants/Queue/Scheduler и существующий Admin UI.
- [x] Native smoke и настоящий локальный TLS fixture; PostgreSQL chain добавлен в CI.
- [ ] Подтвердить PostgreSQL, реальную VMmanager 6 установку и production build/E2E на staging.
- [ ] 0.4.5 — SSH & WinRM Connectors.

### 0.4.5 — SSH & WinRM Connectors (рабочий код)

- [x] SSH transport с password/private key, pinning и операторским known_hosts; фиксированный Linux collector.
- [x] WinRM HTTPS Basic с проверкой TLS и фиксированными CIM-запросами; сбор ОС, CPU, RAM, дисков, интерфейсов.
- [x] Общие health/inspect/sync/validate_rotation, Vault grants, Queue/Scheduler, Registry и Reconciliation; hardware в Inventory с provenance.
- [x] Native smoke и реальный TLS WSMan fixture; CI SSH fixture и PostgreSQL hardware test.
- [ ] Подтвердить SSH fixture с установленной зависимостью, реальный Windows Server, PostgreSQL и production build/E2E на staging.

## 0.8.8 — Network Configuration Backup

- [x] Нативный RouterOS 7 export, шифрование, версии, diff, скачивание и ручные/плановые сборы.
- [x] Миграция 0060, RBAC, аудит, Admin UI, SDK и тесты.
- [ ] Live acceptance на реальном RouterOS и production deployment.

## 0.8.9 — OS / Network Admin UI & E2E

- Реализованы специализированный OS / Network центр, SQL Dashboard, навигация Workspace, карточки, планы и резервные копии.
- Добавлены TLS-интеграционный и браузерный E2E сценарии; полный staging/live acceptance требуется для stable.

## 0.9.1 — Reproducible Build & Dependency Stability

- [x] SDK lock, pinned Node/npm/Composer toolchain and PHP solver platform, Linux SSH wheel lock.
- [x] Clean build and validation pipeline, actual SSR smoke, PHPUnit, CI evidence and isolated resolver.
- [ ] Resolve and commit Composer and Admin locks on a network-connected runner; complete online install/build/audits on PHP 8.4/8.5.
- [ ] Confirm reproducibility from a fresh committed checkout; see `docs/Reproducible-Build-0.9.1.md`.

## 0.9.2 — Installation, Upgrade & Migration Stability

- [x] Maintenance admission and version drift guard, offline upgrade journal and full encrypted pre-upgrade backup.
- [x] Atomic migration batches, installer concurrency and identity checks, isolated recovery.
- [x] Native maintenance and migration regressions; PostgreSQL 17/18 upgrade/recovery CI scenario.
- [ ] Complete real PostgreSQL/Redis CI and deployment rehearsal on a retained 0.9.1 build. See `docs/Installation-Upgrade-Migration-0.9.2.md`.

## 0.9.5 — Runtime Reliability & Recovery

- [x] Fenced lease renewal, bounded recovery, CLI watchdog/drain, atomic import checkpoints.
- [x] Independent outbox backoff, invalid schedule isolation, coalesced missed runs, diagnostics.
- [x] Safe abandoned action recovery, connector contention retry, systemd service units.
- [x] Native regression and real PostgreSQL/Redis integration scenarios in CI.
- [ ] Run full PostgreSQL/Redis crash and upgrade acceptance, production build and live device acceptance before stable. See `docs/Runtime-Reliability-Recovery-0.9.5.md`.


## 0.9.6 — Performance & Scalability

- [x] Count-free Inventory pagination, Admin keyset, batch events, stable metric cutoffs and read indexes.
- [x] Executable PostgreSQL and HTTP load harnesses; local liveness load and native regressions.
- [ ] Run PostgreSQL 17/18 benchmarks, full authenticated HTTP load, 24-hour soak and production capacity acceptance. See `docs/Performance-Scalability-0.9.6.md`.

## 0.9.7 — Production Operations & Disaster Recovery

- Managed encrypted backup, drain, off-site verification and recovery drill; operations dashboard and alerting.
- [ ] Real deployment and disaster recovery acceptance.

## 0.9.8 — Full Platform Integration & E2E

- [x] Session CSRF concurrency fix and strict complete browser report gate.
- [x] Executable full HTTP/PostgreSQL/TLS/DR integration journey and staging preflight.
- [ ] Run full PostgreSQL/Redis CI, all browser suites and physical-device acceptance.


## 0.9.9 — Stable Core Release Candidate

- [x] Feature freeze, sealed candidate archive, build/file hashes and locked dependency SBOM.
- [x] Candidate identity in staging checks, executable strict acceptance and 72-hour availability soak.
- [ ] Resolve Composer/Admin locks, complete full build, CI matrix, live acceptance, performance/DR and soak on the same candidate.
- [ ] Review security and compatibility findings before 1.0.0 stable promotion.

## 1.0.1 — Stable Core Acceptance

- [x] Offline upgrade 1.0.0 → 1.0.1, без изменений 64 миграций.
- [x] Фактические storage/Vault round-trip, изоляция PostgreSQL сценариев, отчёт шагов strict и проверка подписанной публикации.
- [x] Защита integrity/HTTP soak и регрессионные проверки.
- [ ] Full production acceptance: PHP/PG matrix, locked build, live devices, browser, capacity, DR, 72h soak and independent approval.

См. [Stable Core Acceptance 1.0.1](docs/Stable-Core-Acceptance-1.0.1.md).


## 1.0.2 — Authentication Core Refactoring

- [x] Единый runtime `SessionService`, локальный вход и внутренний обмен проверенной внешней идентичности на обычную сессию.
- [x] Миграция 0065, сохранение сессий 1.0.1, блокировка повторного подтверждения, локальная MFA и отзыв при отключении идентичности.
- [x] Источник и уровень аутентификации в профиле, аудит, совместимые API и offline upgrade.
- [ ] PostgreSQL/Redis и strict acceptance на production-подобном стенде.
- [ ] 1.0.3 — реальный SkiF4er ID Provider (OIDC discovery, token exchange, проверка подписи/issuer/audience/nonce), затем 1.0.4 — браузерный вход.

См. [Authentication Core Refactoring 1.0.2](docs/Authentication-Core-Refactoring-1.0.2.md).


## 1.0.3 — SkiF4er ID Provider

Рабочий OIDC провайдер: verified TLS Discovery, JWKS/RS256, PKCE S256, code exchange, 5-минутные атомарные browser-bound OAuth-транзакции в PostgreSQL. Имеется реальная команда проверки подключения `skif4er:doctor`; нет открытого маршрута входа до 1.0.4. См. [SkiF4er ID Provider 1.0.3](docs/SkiF4er-ID-Provider-1.0.3.md).


## 1.0.4 — SkiF4er ID Login

- [x] Браузерный OIDC login через реальный PKCE / TLS, session cookie, локальная MFA и операторская привязка.
- [ ] Реальный production-тест SkiF4er ID и 72-часовой soak.

## 1.0.5 — Account Linking & Registration

- [x] Самостоятельная привязка через CSRF+локальную повторную проверку пароля/MFA и browser-bound OIDC callback.
- [x] Отвязка с отзывом внешних сессий; локальные password sessions сохраняются.
- [x] Регистрация новых пользователей по криптографически подтверждённому email_verified=true с opt-in, без автоматического email merge, фиктивного пароля и прав.
- [x] Миграция 0068 и offline upgrade 1.0.4 → 1.0.5; native/PG тесты включены в release gate.
- [ ] Реальный PostgreSQL и SkiF4er ID интеграционный E2E, production build, негативные security тесты, 72h soak.

См. [Account Linking & Registration 1.0.5](docs/SkiF4er-Account-Linking-Registration-1.0.5.md).


## 1.0.9 — Full Auth Integration & Release Candidate (code complete; external acceptance pending)

- [x] Disposable PostgreSQL 17/18 + HTTPS RSA/JWKS/PKCE full login/session test.
- [x] Authentication, account, MFA, SSO and administration PostgreSQL CI matrix.
- [x] Fail-closed live deployed SkiF4er ID readiness and browser/MFA staging acceptance.
- [x] Signed candidate verification requires these mandatory tests in per-step evidence.
- [x] Offline upgrade 1.0.8 to 1.0.9; all 70 SQL migrations unchanged.
- [ ] Execute real PostgreSQL/Redis, actual SkiF4er ID test account login and logout, Nuxt production, full browser E2E and capacity acceptance on staging.
- [ ] Conduct backup/restore DR and 72-hour soak for a specific signed candidate.
- [ ] Promote 1.1.0 to stable only after independently reviewed acceptance evidence.

See `docs/SkiF4er-Full-Auth-Acceptance-1.0.9.md`.

## 1.1.0 — Additional Auth: SkiF4er ID (код интегрирован; stable acceptance pending)

- [x] Сохранены рабочие OIDC login/PKCE, локальная MFA, SSO, Account Linking, Identity Administration и offline recovery.
- [x] Исполняемый offline upgrade 1.0.9 → 1.1.0 с сохранением 70 SQL-миграций и проверяемым backup.
- [x] 1.1.0 поддерживается системой подписанной stable-дистрибуции без обхода приёмки.
- [x] Live issuer gate проверяет точный доверенный кандидат и целостность развёртывания до обращения к provider; CLI ограничен по времени.
- [x] Browser E2E CI получает реальные секреты из GitHub Actions environment и проверяет действующую политику внешнего входа.
- [ ] Выполнить реальные PostgreSQL 17/18, Redis, Nuxt production, SkiF4er ID браузерный E2E, DR, capacity, 72-часовой soak.
- [ ] Получить независимые security/compatibility/capacity/DR approvals и опубликовать подписанный stable release.

См. [SkiF4er Stable Release 1.1.0](docs/SkiF4er-Stable-Release-1.1.0.md).
