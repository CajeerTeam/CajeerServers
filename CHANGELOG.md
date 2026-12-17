## 1.1.1 — OpenAI API Integration (development)

- Production PHP Responses API HTTPS client with `store:false`, verified TLS, bounded payloads,
  explicit model selection, bounded 429 retry and safe error handling.
- Working `ai:ask`, `ai:doctor` and `ai:usage` commands (no browser-facing AI API yet).
- Private file API key, PostgreSQL monthly budget reservation, actual token accounting,
  and conservative retention for uncertain requests; migration 0071.
- Real local HTTPS integration tests and PostgreSQL acceptance tests. The OpenAI live
  acceptance gate is required for strict release verification; it was not run here.
- Immediate offline upgrade 1.1.0 -> 1.1.1 and signed distribution support.

## 1.1.0 — Additional Auth: SkiF4er ID (public release candidate)

- Supported offline upgrade from 1.0.9 to 1.1.0 with the existing encrypted backup and 70 immutable SQL migrations.
- Enabled signed candidate distribution and independently approved stable install for 1.1.0; approval remains impossible without strict acceptance and 72-hour soak evidence.
- Hardened live provider acceptance: trusted candidate SHA-256, full sealed deployment byte verification, bounded OIDC diagnostics and exact pinned issuer.
- Completed staging CI wiring for the real SkiF4er ID user, provider URL, MFA seed and browser selectors; preflight checks live external-login policy and provider origin.
- Added native fail-closed regression and tested the real signed distribution code path. Source release stays in `development` until external production acceptance.

## 1.0.9 — Full Auth Integration & Release Candidate

- Execute complete HTTPS/OIDC RSA+PKCE authorization and PostgreSQL session journey against disposable PG17/18 with real TLS socket; reject browser-state, nonce, PKCE and replay attacks.
- Include all five SkiF4er PostgreSQL integration scenarios in CI, with isolated test databases; do not report skipped integration checks as successes.
- Gate strict acceptance on live deployed SkiF4er ID HTTPS discovery/JWKS with pinned issuer and on full browser SSO login, local MFA, session source and logout checks.
- Require real provider staging credentials, per-provider selectors and first-pass Playwright results; reject missing/skipped tests in signed candidate evidence.
- Support offline upgrade 1.0.8 -> 1.0.9, preserve 70 SQL migrations and existing accounts/sessions. Production acceptance and signed stable promotion are NOT claimed.

## 1.0.8 — Security & Recovery

- OIDC network requests now resolve and pin DNS endpoints to the validated IP used for the TLS connection, rejecting private/reserved destinations and unexpected redirects. Public HTTPS discovery/JWKS/token exchange remains functional; explicit localhost fixture exception is local-only and CA-pinned.
- OAuth start and callback are limited with PostgreSQL-backed durable per-client-address budgets, including failed attempts.
- Bounded `security:prune` now covers expired OIDC transient/replay/SSO revocation records without deleting the audit log.
- Offline `auth:recover-local` recovers an existing administrator under exclusive maintenance lock, rotates the password, reactivates the account, disables external bindings, revokes sessions, tokens and sensitive grants and records an audit event. Resetting lost MFA requires two explicit flags.
- Added executable regression checks for SSRF address policy, offline recovery input validation and real local TLS OIDC transport. Production IdP/DB/DR checks remain mandatory before stable publication.

## 1.0.7 — Identity Administration

- DB-enforced provider policy, admin identity revoke/enable/unlink, RBAC and audit, diagnostics and admin panel.

## [1.0.5] — 2026-12-17 — SkiF4er ID Account Linking & Registration

## [1.0.6] — MFA, Sessions & SSO
- Signed OIDC back-channel logout (RS256, issuer/audience/events/jti) with PostgreSQL replay defense.
- Provider `sid` binding for session-targeted revocation, SHA-256 at rest, and callback/logout race protection.
- Local session revocation from user settings including fresh TOTP/recovery code when MFA is enabled.
- Optional RP-initiated logout using pinned discovery metadata and explicitly configured same-origin return URI; local logout remains independent of IdP availability.
- Release and migration validation updated for `0069_sso_sessions_logout.sql`; previous migrations unchanged.


- Implement self-service OIDC linking with CSRF, password/MFA reauthentication, session and browser binding, one-use callback and audited binding by issuer + subject only.
- Implement secure account unlink: revoke linked external sessions using foreign-key cascade, keep existing password sessions. Only password-backed users can self-unlink.
- Add opt-in OIDC registration from signed `email_verified=true` claims: no auto-merge, no roles, no workspaces, NULL local password, isolated registration collisions.
- Add Nuxt profile controls, JWT verified-email handling, routes, migration 0068 and offline upgrade 1.0.4 to 1.0.5.
- Add smoke and isolated PostgreSQL integration tests. Stable channel remains gated on a real deployment and strict acceptance.

## [1.0.4] — 2026-12-17 — SkiF4er ID Login

- Deliver live GET `/auth/skif4er/start` and `/callback` browser redirects, verified OIDC authorization code exchange, confidential token verification, and local signed-in session for an existing issuer/subject identity.
- Introduce distinct short-lived Secure HttpOnly SameSite=Strict MFA ticket, AEAD-encrypted verified proof and durable 5-attempt limit in PostgreSQL migration 0067, with separate Nuxt TOTP/recovery confirmation; retain local MFA and existing external assertion replay protection.
- Emit multiple independent Set-Cookie headers, clear transient cookies, avoid leaking OIDC secrets or account existence via callback, and reject cross-origin MFA mutations.
- Add operator-only `skif4er:link` for an externally verified subject from private 0600 file; do not auto-link by email, register users or grant privileges.
- Add real native cookie/router smoke and optional isolated PostgreSQL MFA E2E; retain live TLS OIDC verification from 1.0.3. Offline upgrade only 1.0.3 → 1.0.4, preserving all 66 previous migrations.
- Source remains `development` until real SkiF4er ID registration, PostgreSQL, Nuxt production, browser E2E, signed release candidate, DR and soak acceptance pass.

## [1.0.3] — 2026-12-17 — SkiF4er ID Provider

- Implement live OpenID Connect discovery and JWKS retrieval with pinned HTTPS issuer origin, verified TLS, no redirects and bounded timeouts/responses.
- Implement authorization code + PKCE S256, confidential client_secret_basic token exchange, RS256 JWT/JWKS signature and claims verification including nonce, issuer, audience, azp and optional at_hash.
- Implement encrypted, browser-bound, single-consumption PostgreSQL OAuth transactions (migration 0066) integrated with existing verified external session handoff. No public login route or automatic account linking.
- Add CLI `skif4er:doctor` that makes real discovery/JWKS HTTPS requests; native JWT security regression tests. Strict release gate retained in development channel.
- Support offline upgrade 1.0.2 → 1.0.3 preserving all 65 previously published migration checksums.

## [1.0.2] — 2026-11-15 — Authentication Core Refactoring

- Share credential issuance, authentication, live-session checks and local MFA between password and trusted external identity exchange.
- Migration 0065 preserves existing sessions and adds source, authentication time, immutable issuer/subject bindings, one-use assertion digests and automatic revocation when a binding is disabled or removed.
- Serialize first and subsequent login attempts; audit success/failure method without provider secrets. Expose session source and MFA level in the existing settings UI and OpenAPI.
- Keep password login, CSRF, read-only API tokens, RBAC and workspace policy; no public external endpoint, automatic registration or email matching.
- Upgrade exactly 1.0.1 to 1.0.2; retain all 64 previous migration checksums and signed strict release acceptance. Add PostgreSQL regression scenarios for local/external session lifecycle, MFA and migration compatibility.
- Source remains development; actual PostgreSQL/Redis, production build and provider integration acceptance are not assumed.

## [1.0.1] — 2026-11-15 — Stable Core Acceptance

- Support offline upgrade from exactly 1.0.0, preserve all 64 migrations and previous completed journal.
- Require real storage write/read/delete and Vault encrypted transactional round-trip in strict deployment verification.
- Isolate PostgreSQL acceptance scenarios in fresh generated databases; propagate failed test and cleanup exit status.
- Require version/candidate-bound strict per-step evidence (format 3 acceptance) for signed 1.0.1 publication and installation; keep format 2 for previously accepted 1.0.0.
- Reject unsafe file permissions/hardlinks and aliased report paths; strengthen HTTP soak cache/content-type/deadline validation and recheck deployment after strict tests.
- Production channel remains development until actual full staging/live/soak acceptance and independent signed approval.

## [1.0.0] — 2026-11-15 — Stable Core Release

- Reject local storage roots overlapping source code, web root or installation state, including aliases and not-yet-created paths; share the guard across runtime, backup, restore and deployment checks.
- Drain new admissions before maintenance; allow offline release diagnostics; require exact 0.9.9 source marker and preserve all 64 SQL migrations.
- Fix strict deployment verification of compiled SDK without development node_modules, installation version, full migration set and actual deployed runtime configuration. Normalize portable output symlinks before sealing.
- Verify the exact deployed file tree and run sealed SSR, full capacity benchmark, strict integrations and 72-hour HTTP soak. Protect acceptance evidence against races and accidental overwrite.
- Publish and install an immutable stable archive only with matching complete acceptance evidence and independently trusted signature; no automatic stable claim or GitHub publication.
- Native and SDK checks executed; Composer/Admin locked build, real PostgreSQL/Redis/live/browser/soak and final signed approval remain release blockers. Source channel remains development.

## [0.9.9] — 2026-11-15 — Stable Core Release Candidate

- Freeze features and preserve all 64 migrations. Require exact 0.9.8 installation marker for new offline upgrade.
- Seal committed source, vendor and compiled outputs with SHA-256, deterministic archive metadata and CycloneDX locked dependency inventory. Verify deployed files and require matching candidate ID in staging probes.
- Run strict acceptance plus a fail-closed 72-hour availability soak; emit success evidence only on completion. Full acceptance and missing Composer/Admin locks remain blockers.

## [0.9.8] — 2026-11-15 — Full Platform Integration & E2E

- Fix cross-tab CSRF races with session-bound, domain-separated HMAC and legacy hash migration.
- Add disposable real HTTP/PostgreSQL/Scheduler/worker/TLS fixture/backup/restore journey, including recovered API verification.
- Require every browser suite and first-pass test; reject skipped or partial reports and mismatched/unready staging. Provision an isolated Vault viewer; enable all staging scenarios.
- Integrate full HTTP journey into PostgreSQL CI and strict verification. Offline upgrade 0.9.7 → 0.9.8, no new migrations. Live and full deployment acceptance remain mandatory.

## [0.9.7] — 2026-11-15 — Production Operations & Disaster Recovery

- Add exclusive admission drain for managed full backups, verified encrypted off-site publication, authenticated retention and durable status.
- Restore into a separate empty database, validate migration history, CMDB, recovered APP_KEY/MFA and Vault via a real recovery drill; refuse live storage and source DB overwrite.
- Extend authenticated Admin overview and Prometheus with queue leases, scheduler lag, storage, backup and off-site status; add alert rules, backup timer, Nuxt SSR and dedicated PHP-FPM configuration.
- Offline upgrade 0.9.6 → 0.9.7, no new migrations. PostgreSQL/Redis live recovery and deployment acceptance remain mandatory.

## [0.9.6] — 2026-11-15 — Performance & Scalability

- Add optional count-free inventory pages, Admin keyset navigation, scoped set-based IP search, and indexes for active asset sorts/filters, groups and event feeds.
- Batch system event writes; avoid steady-state metric quota scans; use stable retention cutoffs.
- Add disposable PostgreSQL benchmark and authorized read-only HTTP load driver, executable regression and CI coverage.
- Offline upgrade 0.9.5 → 0.9.6 via migration 0064. PostgreSQL performance and full production capacity acceptance remain required.

## [0.9.5] — 2026-11-15 — Runtime Reliability & Recovery

- Renew PostgreSQL and Redis job leases with receipt fencing, bound expired-job sweeps, preserve JSON payload identity and reject connector work in the generic Redis queue.
- Add CLI worker watchdogs and graceful drain; import workers renew around atomic row checkpoints and final commit. Lost ownership never retries a finished handler.
- Persist per-message Scheduler outbox retries with capped exponential backoff and jitter, quarantine invalid schedules, coalesce missed occurrences, and expose pending deliveries and expired leases.
- Bound connector recovery, classify contention and jitter retries; explicitly recover abandoned dispatch intents to unknown without another POST.
- Add service units, worker/queue regressions, real PostgreSQL and Redis CI scenarios, and 0.9.4 → 0.9.5 offline upgrade through migration 0063.

## [0.9.4] — 2026-11-15 — Database & Data Integrity

- Enforce workspace CIDR non-overlap with a PostgreSQL GiST exclusion constraint, even under concurrent transactions.
- Keep observation provenance complete, compare connector metadata canonically without ignoring scalar type changes, close stale cross-workspace conflicts, and reset observation cursors on transfer.
- Commit import observations, receipts and progress atomically; enforce contiguous import checkpoints in PostgreSQL.
- Extend CMDB integrity diagnostics and add confirmed offline repair of missing manual provenance.
- Support 0.9.3 → 0.9.4 offline upgrade; retain existing data, grants, and immutable historical migrations.

## [0.9.3] — 2026-11-15 — Security & Access Control Hardening

- Synchronize 58 runtime/SQL RBAC permissions and retain denied RBAC audit events on transaction rollback.
- Permanently invalidate Vault and service grants on account/role/workspace/MFA/password security changes; migration 0061 revokes legacy grants and pauses plans. Fresh MFA delegation is required.
- Enforce sensitive collector permissions on admission, execution, commit, history, plans, direct discovery and full run exports; preserve workspace membership isolation.
- Recheck live sessions for MFA and Vault operations, serialize step-up against membership changes, enforce actor-wide throttling, independent Vault key material and private key files.
- Block IPv6 transition-address policy bypasses and redact credential text and arbitrary HTTP path parameters from application logs.
- Support offline upgrade 0.9.2→0.9.3 and preserve prior completed upgrade journal. Add native and PostgreSQL regression coverage; full live/DB and build acceptance still required.

## [0.9.2] — 2026-11-15 — Installation, Upgrade & Migration Stability

- Add single-host maintenance admission, version drift protection and offline resumable upgrade from 0.9.1 with authenticated full backup, atomic migrations and readiness gate.
- Add isolated recovery of the source release database and files, with migration and installation identity validation.
- Harden installer DB session lock, Web Installer token validation, private password files, durable environment/marker writes and PostgreSQL preflight. Prevent online pending migrations on installed systems.
- Add native lock and migration regression coverage and real PostgreSQL 17/18 + Redis upgrade/recovery integration in CI.
- No new schema migration; existing 0001–0060 files remain byte-identical. Full production acceptance is still required; dependency blockers from 0.9.1 remain.

## [0.9.1] — 2026-11-15 — Reproducible Build & Dependency Stability

- SDK: npm v3 lock with actual TypeScript 5.8.3 registry integrity; PHP resolution platform pinned to 8.4.0; exact Node/npm/Composer release toolchain.
- Linux CPython 3.12 x86-64 SSH dependency hashes, isolated wheel-only installation, PyPI wheel hash/advisory audit and dependency/import checks.
- Isolated maintainer lock resolution, security audits, clean locked build, PHPUnit, production Nuxt SSR smoke and source/input/output checksums. CI runs the new checks and can generate candidate lockfiles without pushing commits.
- Full Composer/Admin locks and full online build remain unverified and are required before production release; development channel retained. No migration.

## [0.9.0] — 2026-11-14 — OS / Network Connectors Stable

- SSH drains stdout/stderr through EOF, including late channel data; HostTransport uses monotonic deadline and validates credential/provider.
- WinRM correlates SOAP faults and CommandState, bounds per-call deadlines; PowerShell metrics reject missing CIM fields and emit UTF-8.
- Linux CPU probe retries invalid tick deltas, verifies identity around metrics; PHP validates integer byte totals.
- SNMP accepts zero interfaces, rejects a changing interface count, uses monotonic deadlines.
- RouterOS exports verify native byte length before/after reads, handle short nonempty chunks, reject truncated export and retain cleanup.
- Operator live acceptance CLI runs all four production drivers, verifies expected device/interface, metrics/scopes/events/export, emits safe report and fails closed. Required by strict release verification.
- Added native Windows PowerShell 5.1 CI job and transport/acceptance regression tests. No schema migration. Development channel retained pending live/staging verification.

## [0.8.9] — 2026-11-14 — OS / Network Admin UI & E2E

- Самостоятельный OS / Network центр с Dashboard, поиском, пагинацией, deep links и специализированными разделами Linux / Windows / SNMP / RouterOS.
- Точные SQL-агрегаты по Workspace, состояния сохранённых снимков и запусков, безопасный переход к Inventory, событиям, метрикам, топологии, планам и backup.
- Браузерный E2E на реальном API/worker и TLS-стенде RouterOS, regression PostgreSQL ACL и транспортные проверки. Канал development до staging/live acceptance.

## [0.8.8] — 2026-11-14 — Network Configuration Backup

- Реальный RouterOS 7 compact export через pinned HTTPS REST, с временным файлом, ограниченным чтением и удалением.
- Зашифрованные immutable версии, дедупликация без времени экспорта, ограниченный построчный diff и скачивание исходного `.rsc` с SHA-256.
- Ручные и плановые сборы через существующую очередь, отдельные права, аудит, миграция 0060 и ротация Vault.
- Admin UI, OpenAPI, TypeScript SDK, TLS и PostgreSQL regression. Канал development до live acceptance.

## [0.8.7] — 2026-11-14 — Syslog & System Events

- Syslog receiver: TLS с клиентским сертификатом, TCP/UDP с явным opt-in, RFC3164/5424, bounded framing.
- `ssh.events`, `winrm.events`: сохраняемые курсоры, дедупликация, атомарное сохранение и retention.
- Отдельное право `system.events.read`, поиск и пагинация в Admin UI.

## [0.8.6] — 2026-11-14 — Network Topology & IPAM

- Проекция текущих сетевых снимков шести провайдеров, связи интерфейсов и двусторонние LLDP-наблюдения, диагностика повторяющихся IP/MAC/CIDR.
- Аддитивный импорт SSH/WinRM/RouterOS в IPAM с точной CMDB identity, provenance, блокировками и защитой ручных записей; миграция 0058.
- Admin UI, API/SDK, регрессионные проверки; канал development до strict acceptance.

## [0.8.4] — 2026-11-14 — Advanced SNMP Discovery

## 0.8.5 — RouterOS API Integration

- RouterOS 7 read-only HTTPS REST, pinned TLS and identity, Vault credentials, inventory, networks, routing, firewall metadata and metrics.
- Scoped snapshots, collection history, Admin UI and SDK; isolated HTTPS regression tests.


- SNMPv3 authPriv discovery устройства, ENTITY-MIB, IF-MIB/IF-X-MIB, IP-MIB, VLAN/Q-BRIDGE и LLDP с точным сопоставлением портов.
- Ограниченный multi-varbind GETNEXT, fallback, проверка идентичности и uptime; независимые Inspect-снимки, история, API/SDK и Admin UI.
- Миграция 0056, тесты MIB и native SNMP integration; канал development до строгой приёмки.

## [0.8.3] — 2026-11-14 — Windows Discovery

- Реальные фиксированные PowerShell/CIM/registry пробы через pinned WinRM HTTPS: system, software, services, storage, network, updates.
- Независимые снимки и история, PostgreSQL 0055, API, SDK и Admin UI.
- Нормализация, TLS/WSMan fixture и PostgreSQL/worker regression. Канал development до live acceptance.

## [0.8.2] — 2026-11-14 — Debian / Ubuntu Discovery

- Реальные фиксированные SSH-пробы system/software/services/storage/network, проверка identity и ограничений вывода.
- Независимые PostgreSQL-снимки с контролем ревизий, история collection runs, API, SDK и Admin UI.
- Проверки фактических локальных проб, нормализации и политики исполнения; расширение SSH integration fixture.
- Канал development до строгой приёмки.

## [0.8.1] — 2026-11-14 — OS / Network Connection Profiles

- Рабочие профили SSH/WinRM/SNMP: per-target SHA-256 pin, привязка к machine-id/MachineGuid или engineID/sysObjectID.
- Проверка до отправки SSH/WinRM credentials, SNMPv3 authPriv identity до/после сбора; обязательный режим, MFA/If-Match, ревизии и аудит.
- Runtime, коллекции, метрики, ротация, Admin UI и SDK/OpenAPI; новые протокольные тесты.

## [0.8.0] — 2026-11-14 — VMmanager Integration Stable

- Серверный запрет действий по неполному, устаревшему или датированному будущим guest inventory; строгая привязка Consul-задачи к гостю при сверке.
- IPAM: запрет импорта адресов с неподтверждённой принадлежностью к пулу или конфликтом userspace.
- Исполняемая read-only live acceptance CLI VMmanager с проверкой ожидаемых ресурсов, связей и preflight KVM/LXD; обязательная live-приёмка в strict gate и TLS regression.
- Канал development до подтверждения полного production gate.

## [0.7.9] — 2026-11-14 — VMmanager Admin UI & E2E

- Рабочая панель `/vmmanager`: scope, навигация, discovery, метрики, планы, контекстные действия KVM/LXD.
- Sync Dashboard: свежесть, полнота, последняя попытка и успешный сбор, курсор задач, расписания; фильтр успешных запусков в API/SDK.
- Изолированный TLS fixture VMmanager, обязательный Playwright сценарий, тесты навигации и freshness.

## [0.7.8] — 2026-11-14 — Safe Action Dispatcher

- Реальные start/stop/restart VMmanager KVM/LXD через pinned HTTPS, повторный preflight, отдельное RBAC-разрешение, MFA, durable intent и запрет повтора POST.
- Consul ID корреляция, проверка обеих задач restart и конечного состояния гостя, reconciliation в vmmanager.tasks, Admin UI, SDK и миграция 0052.

## [0.7.7] — 2026-11-14 — Task History & Events

- Рабочий `vmmanager.tasks`: pinned HTTPS, keyset high-water cursor, bounded replay, polling nonterminal tasks, state transitions and deduplication.
- Атомарное хранение PostgreSQL, история событий, пагинация, Admin UI, SDK, миграция 0051 и регрессионные тесты.

## [0.7.6] — 2026-11-14 — Storage & Templates Discovery

- Рабочие Inspect-сборщики `vmmanager.storage` и `vmmanager.templates`: storage, capacity, guest disks, OS, presets, images и ISO.
- Pinned HTTPS, scoped catalog completeness, точные MiB, привязка дисков и ОС, атомарное хранение, история, Admin UI, SDK и миграция 0050.

## [0.7.5] — 2026-11-14 — Network & IPAM Discovery

- Рабочий `vmmanager.network`: сети, IP-пулы, IPv4/IPv6, NIC и привязки к гостям через IPmanager API v3.
- Атомарный Inspect/Sync, provenance IPAM, безопасный повторный импорт, конфликтные CIDR/адреса, защита ручных правок, история и Admin UI.

## [0.7.4] — 2026-11-14 — VM & Container Inventory

- Рабочий коллектор `vmmanager.guests`: pinned HTTPS, keyset host/node discovery, нормализованная конфигурация KVM/LXD, точные MiB, диски, NIC/IP, ОС и размещение.
- Атомарный текущий снимок/история, Sync с существующими host ID, защита ограниченной видимости и cluster scope; Admin UI, SDK, миграция 0048 и TLS regression coverage.

## [0.7.3] — 2026-11-14 — Cluster & Server Discovery

- Реальный сбор VMmanager cluster/node через проверенный профиль, keyset pagination, нормализованные CPU/RAM/storage и membership.
- Транзакционное сохранение текущего снимка и истории, Inspect/Sync, Admin UI и SDK. Защита от cross-collector absence.

## [0.7.2] — 2026-11-14 — API Authentication & Capabilities

- VMmanager API client for auth/v4, vm/v3 and ip/v3 with bounded allowlisted read requests and safe error envelopes.
- Authenticate via whoami before/after discovery, preserve principal consistency and disable missing-resource reconciliation for scoped/delegated credentials.
- Health reports live read capability probes and configured credential expiry; Vault accepts optional UTC expiry and rejects expired credentials before I/O.
- Admin/SDK/OpenAPI diagnostics and TLS regression coverage. Existing credential and profile schema unchanged; no migration required.

## [0.7.1] — 2026-11-13 — VMmanager Connection Profile

- Persist scoped VMmanager TLS profiles, verify leaf SHA-256 before sending tokens and an exact visible node identity before/after discovery.
- Apply trust to health, inventory, metrics, workers and credential rotation; optional mandatory profile mode and readiness probe.
- Owner/MFA/If-Match profile edits with execution fencing, immutable anchor identity and explicit pin replacement. Existing CA-only targets remain compatible.
- Admin profile editor and typed health diagnostics, SDK/OpenAPI, migration 0046 and expanded real TLS regression tests.

## [0.7.0] — 2026-11-13 — Proxmox Integration Stable

- Fix automatic snapshot delete/rollback reconciliation using a shared map of all 14 PVE action workers.
- Recover unknown UPIDs with bounded independent polling; preserve confirmed terminal results and first end time. Validate remote task status identities in history and action refresh.
- Reserve PBS discovery budget for datastore identities, capacities and all supported job types before deep backup enumeration. Partial coverage remains explicit.
- Add executable read-only PVE/PBS live acceptance, strict release gate and TLS fixture tests; include missing snapshot/PBS tests in CI.
- Migration 0045 adds an index for unknown task recovery. Existing migration checksums unchanged. Development channel until full deployment verification.

## [0.6.9] — 2026-11-13 — Proxmox Admin UI & E2E

- Dedicated `/proxmox` workspace console with PVE/PBS target selection, scoped deep links, cluster/guest/storage/task/backup views and collection plans.
- Focused guest management uses exact scoped Inventory lookup, the existing dispatcher, MFA, snapshot and native console operations; stale and historical guest rows cannot launch focused actions.
- Critical browser scenario exercises real PHP APIs, Vault, workers and the isolated combined PVE/PBS HTTPS fixture. Release report requires the suite to execute successfully.

## [0.6.8] — 2026-11-13 — Backup Server Integration

- Native read-only PBS 3/4 API token connector with TLS trust, Vault health/rotation validation and scheduled `pbs.backups` collection.
- Discover visible datastores, capacity, namespaces, VM/CT/host backup groups, snapshots and sync/verification/prune/GC jobs; preserve byte counts as decimal strings and report incomplete sections.
- Transactional scoped current snapshot and run history, Admin UI and SDK; migration 0044 extends provider binding and health constraints without editing previous migrations.
- No remote mutations, restore, tape operations or PVE backup scheduling in this release.

## [0.6.7] — 2026-11-13 — Snapshots & Console Access

- Live QEMU/LXC snapshot list and native console hand-off through verified PVE profiles; independent browser authentication, no token or ticket disclosure.
- Execute disk snapshot create/delete/rollback through the existing durable dispatcher, exact snapshot confirmation, revision fencing, guest lock, MFA and UPID reconciliation. Rollback requires a stopped guest and rejects saved RAM state.
- Admin UI, TypeScript SDK, OpenAPI and migration 0043; snapshot policy and HTTPS integration checks.

## [0.6.6] — 2026-11-13 — Safe Action Dispatcher

- Execute direct QEMU/LXC start, graceful shutdown, hard stop and reboot via the verified primary PVE endpoint; validate live guest state, node, config digest, locks, template and HA ownership before dispatch.
- Preserve MFA, exact confirmation, durable intent, idempotency, workspace isolation and UPID validation; reconcile submitted actions from authorized task history collection without repeating POST.
- Expand existing API, Admin UI and SDK; migration 0042 preserves prior history.

## [0.6.5] — 2026-11-13 — Task History & Events

- Collect PVE node task archives and active tasks via verified HTTPS; durable UPID cursor, bounded backfill, archive head follow, pending status polling and explicit partial states.
- Atomically persist scoped tasks and deduplicated discovery/completion/outcome events with job fencing; add keyset-paginated Admin UI/API/SDK and migration 0041.

## [0.6.4] — 2026-11-13 — Storage & Network Discovery

- Execute `proxmox.storage-network` against verified PVE 8/9 profiles: cluster storage definitions, per-node storage status/capacity and volume content, configured network/SDN interfaces and guest disk/NIC attachments.
- Resolve local/shared storage identity, volume and bridge references, bridge/bond/VLAN/OVS topology; retain exact byte counts and expose ACL/budget/size/offline partial states without deletion.
- Persist scoped snapshots and immutable run history atomically, reuse guest identity guard and revision fencing; add Admin UI, SDK, migration 0040 and regression/TLS/PostgreSQL coverage.

## [0.6.3] — 2026-11-13 — VM & LXC Inventory

- Execute `proxmox.guests` with verified PVE profiles, bounded QEMU/LXC configuration and runtime projection, migration recheck and partial ACL handling.
- Save current guest state and immutable run history with revision fencing, last-known configuration timestamps and durable guest identity evidence. Reject known VMID type/fingerprint conflicts atomically.
- Add guest inventory panel, protected current state endpoint, typed SDK, migration 0039 and regression tests.

## [0.6.2] — 2026-11-13 — Cluster & Node Discovery

- Execute `proxmox.cluster` using verified PVE profiles, membership/quorum and allowlisted physical node status; standalone and partial visibility are explicit.
- Persist scoped current snapshot and last-known node details transactionally with connector runs; reuse Inventory stable identities, preserve guests and manual data, and never infer absence from PVE ACL-filtered lists.
- Add current cluster endpoint, filtered run history, admin display, typed SDK, migration 0038 and expanded TLS/PostgreSQL tests.

## [0.6.1] — 2026-11-12 — Connection Profiles & API Client

- Persist optional PVE trust profiles in existing connector targets; owner/MFA configuration, immutable cluster identity and version fencing.
- Shared PVE API client with certificate SHA-256 pinning before credentials, version/cluster/permissions diagnostics and whole-read failover on transient errors only.
- Preserve Vault, collectors, metrics, existing power actions and task tracking; primary-only rotation and write dispatch, optional mandatory profiles.
- Admin trust profile editor, typed SDK health method, migration 0037 and actual two-endpoint TLS fixture; PostgreSQL upgrade scenario in strict gate.

## [0.6.0] — 2026-11-12 — Data Collection Layer Stable

- Preserve large metric integers and precise decimal text through script normalization and import/export; explicit decimal strings and counter kind.
- Import portable JSON archives with strict projection and destination provenance, reject series identity collapse and forged fields.
- Enforce export expiry at download, fair export worker scheduling and script execution history retention with migration 0036.
- Read-only collection integrity diagnostics in the strict deployment gate; locked build command, dependency resolution separation and build checksums.
- Regression coverage for numeric precision, export/import and diagnostics; production channel remains gated by the real integration suite.

## [0.5.9] — 2026-11-12 — Data Collection Admin UI & E2E

- Workspace-scoped collection center, live registry, plans, runs, metrics, ingestion and exports.
- Fixed script parser request validation, import row errors, source permissions, polling and verified downloads.
- Real staging browser scenario for scheduled collection, signed push, import/export, signed scripts and scope isolation.

## [0.5.8] — 2026-11-12 — Exporters, Manual Import & Data SDK

- Manual JSON/CSV preview and confirmed durable import with source-bound grants, provenance, deduplication and row errors.
- Bounded durable JSON/CSV/OpenMetrics exports, custom exporter SDK, scoped range queries, retries, cancel, checksum downloads and retention.
- Signed operator-configured HTTPS artifact delivery, TypeScript SDK, Admin UI, PostgreSQL migration 0035 and integration scenarios.

## [0.5.7] — 2026-11-12 — Webhook & Event Data Ingestion

- Signed external metrics, event and observation batches with Vault-encrypted source keys, scoped grants, durable inbox, deduplication, quotas and atomic processing.
- PostgreSQL event history, metric provenance, retry/redrive, worker/retention timers, Admin UI, TypeScript SDK and external Python sender.
- Local smoke and HTTPS integration tests, PostgreSQL integration scenario; existing connector refresh webhooks unchanged.

## [0.5.6] — 2026-11-12 — Metrics Scraping & Time-Series Storage

- Реальные метрики через шесть именованных collectors, безопасный HTTPS /metrics.
- PostgreSQL partitioned samples, атомарная запись, range queries, aggregates, counter rate и retention.
- Admin UI, SDK, migration 0033 и тесты.

## [0.5.5] — 2026-11-12 — Collection Jobs, History & Scheduling

- Persistent collection plans and dedicated MFA-scoped grants; interval/cron/timezone schedules and optional dispatch jitter.
- Atomic scheduled and manual queue submission, attempt history, bounded retries, pause/resume, cancellation and linked redrive.
- Admin UI, CLI, TypeScript SDK, OpenAPI and isolated PostgreSQL integration tests.

## [0.5.4] — 2026-11-12 — Output Parsers & Data Normalization

- Actual bounded JSON, CSV, key-value and Prometheus text parsers in the script worker; signed parser/output schema and legacy signature compatibility.
- Typed observations, metrics and events with validation, deduplication within batches and safe failure without partial results.
- Sample parsing without execution, UI policy selection, normalized Inventory Import download and regression tests.

## [0.5.3] — 2026-11-12 — Secure Script Execution & Dry Run

- Durable one-shot script executions, MFA, live signature and scope checks, cancellation and history.
- Local Bash/Python/PowerShell through a fail-closed bubblewrap sandbox; fixed remote collectors through Vault and Connector Runtime.
- Validate without execution; preview and execute produce bounded JSON results without Inventory writes.

## [0.5.2] — 2026-11-12 — Script Registry & Signed Templates

- Реестр скриптов, неизменяемые версии, Ed25519, MFA-утверждение и отзыв, шаблоны и проверка параметров.
- Исполнение произвольного кода не включено до защищённого runner.

## [0.5.1] — 2026-11-12 — Collector Runtime & Registry

- Executable collector registry for five built-in drivers and installed custom connectors.
- Named collection jobs use existing Vault grants and connector workers; normalized snapshots and Inventory updates commit atomically.
- Collector selection in Admin UI, CLI and TypeScript SDK; migration 0029 preserves prior runs.
- Bounded snapshots, grant scope checks and regression tests.

## [0.5.0] — 2026-11-12 — Connector Framework Stable

- Bounded TLS transport: absolute I/O deadline, strict HTTP framing and chunked responses, finite error classifications.
- Connector runtime rechecks live RBAC and manual MFA session before persisting results; active bindings cannot bypass rotation validation when a driver is unavailable.
- Durable connector queue recovery, compact delivery acknowledgements, immediate queued cancellation, consistent scheduler lock order.
- Registry SDK v1 capability stability and validation of non-empty health/rotation results. Existing actions can be resolved even when new write actions are disabled.
- Connector readiness command, regression suite and stricter release verification; full deployment still requires resolved dependencies and the isolated integration matrix.

## [0.4.9] — 2026-11-12 — Connector Admin UI & E2E

- Полный цикл управления подключениями в `/connectors`: поиск, фильтры, пагинация, настройки, Vault-привязки, health и Discovery.
- Service grants и расписания с MFA, история/отмена запусков и автообновление; webhook sources, одноразовый ключ, rotation/revoke и redrive; Proxmox power actions с явным подтверждением и проверкой UPID.
- Серверные фильтры, политика write-actions, актуальная версия credential в binding metadata и операция в run history. Без новых миграций.
- Реальный staging E2E с изолированным HTTPS Proxmox fixture, PostgreSQL, Vault, Scheduler, Worker; динамический TOTP, RBAC и Workspace isolation.

## [0.4.8] — 2026-11-12 — Connector Actions & Extension SDK

- Proxmox QEMU start/shutdown with opt-in, RBAC, MFA, ETag, explicit confirmation, idempotency, durable intent and remote UPID status. No automatic write retry.
- Trusted custom PHP connector registration, SDK HTTP helper and real HTTPS example; typed TypeScript session API client.
- Migration 0028, REST/OpenAPI, TLS fixture, SDK and PostgreSQL integration tests.

## [0.4.7] — 2026-11-12 — Connector Webhooks, Events & Signed Payloads

- Signed target-scoped event inbox, Vault-encrypted source keys, rotation/revocation, durable atomic dispatch to existing connector sync worker.
- HMAC timestamp/source/raw body verification, event-ID deduplication, safe normalized metadata, dead-letter status and redrive with live sync grant.
- Migration 0027, REST/OpenAPI, source revocation fencing and master-key rewrap; smoke and PostgreSQL integration scenarios.

## [0.4.6] — 2026-11-12 — SNMP & Connector Health

- Исполняемый SNMPv3 authPriv и опциональный SNMPv2c, read-only GET/GETNEXT, MIB-инвентаризация.
- Network device metadata с provenance, stable endpoint identity и безопасной reconciliation.
- Постоянное состояние доступности, cooldown/circuit breaker, Scheduler и Prometheus.
- Health в API и Admin UI; миграция 0026.

## [0.4.5] — 2026-11-12 — SSH & WinRM Connectors

- Реальные Linux SSH (password / private key, known_hosts до авторизации) и Windows WinRM (Basic только проверенный HTTPS) через Registry, Vault, rotation proof, Queue/Scheduler и Reconciliation.
- Фиксированные read-only коллекторы: Linux Python `/proc`, `lsblk`, `ip`; Windows PowerShell/CIM через WSMan Create/Command/Receive/Delete. Секреты передаются helper только через stdin, сетевой endpoint pinning, ограничение времени и размера, без произвольных команд.
- Миграция 0025: аппаратные данные `attributes.host_hardware`, стабильный hash machine identity, merge с ручными attributes, ручные hardware override защищены; карточка Inventory показывает данные. PostgreSQL regression добавлен в CI.
- Локальные smoke и WinRM TLS fixture пройдены; полный SSH fixture требует установленного Paramiko, PostgreSQL и Windows staging остаются обязательными для подтверждения эксплуатации.

## [0.4.4] — 2026-11-12 — HTTP Connector & VMmanager Integration

- Рабочий VMmanager 6 API v3 driver (Hosting/Infrastructure), `x-xsrf-token` из Vault, KVM/LXD, health, inspect, sync и pending rotation. DI Registry исполняет Proxmox и VMmanager; существующий Queue/Scheduler и Reconciliation работают без специальных VMmanager ветвей.
- Keyset pagination до исчерпания списков node/host, проверка порядка/дубликатов, parent identity и лимитов; stable numeric IDs, fail-closed при ошибках, без записи raw remote response. Общий HTTPS transport поддерживает оба заголовка, отдельный CA VMmanager, строгий JSON envelope, контроль длины и безопасную классификацию ошибок. Auth failure worker не повторяет.
- Admin UI использует существующий driver catalog и Vault-профили; OpenAPI/CLI/version обновлены. Новых зависимостей и миграций нет. Native regression и оба локальных HTTPS tests прошли. PostgreSQL/Vault/Queue fixture test включён в CI, но требует live DB; настоящий VMmanager, Nuxt build и E2E требуют staging.

## [0.4.3] — 2026-11-12 — Discovery, Sync & Reconciliation

- Реальный общий reconciliation для ручных и фоновых connector runs: устойчивые mapping, migration 0024 без смены UUID, preview, полные/частичные snapshots, generation fencing, транзакционная история.
- Неоднозначность имени блокирует дублирование; REST и Admin UI поддерживают явную привязку ручного asset или подтверждение отдельного создания. Ручные поля защищены. Namespace connector observations зарезервирован.
- Grace period для отсутствующих ресурсов: stale после 2 полных пропусков и 24h, missing после 3 и 72h. Частичные/пустые/ошибочные снимки не удаляют данные; повторное появление сбрасывает счётчики.
- Proxmox сохраняет VMID при переносе и родительский внешний ID; сохранены старые API/CLI/Queue, добавлены resource list/resolve. Интеграционные проверки PostgreSQL и реального appliance обязательны до promotion.

## [0.4.2] — 2026-11-12 — Connector Execution & Secure Service Grants

- Реальные фоновые `inspect`, `sync`, `health` через PostgreSQL queue `connectors`; атомарная постановка, idempotency key, lease recovery, ограниченные retry, отмена, сохранённый результат.
- MFA-делегирование Vault без расшифровки при выдаче: конкретный actor, Workspace, target/credential revisions, asset, purpose, операция и срок действия; worker проверяет актуальные права и привязки до использования секрета и до commit Inventory.
- Фиксированные интервалы, Scheduler tick, CLI и REST управления grant/run. Общий runtime сохраняет прежние синхронные маршруты и external IDs. Redis остаётся доступным для остальных задач.
- Новая PostgreSQL миграция 0023, расширенные smoke и PostgreSQL integration scenarios. Подтверждение live PostgreSQL, реального appliance и production frontend остаётся обязательным перед deployment.

## [0.4.1] — 2026-11-12 — Unified Connector Runtime & Registry

- Proxmox inspect/sync/validate-rotation теперь исполняются через общий DI Registry, типизированный контекст, проверяемые capabilities и валидируемые наблюдения. Добавлены authenticated drivers и health routes.
- Общий TLS-verified HTTPS transport: IP pinning, CIDR allowlist, отказ от redirect, ограничение ответа и времени чтения. Production требует явного `CONNECTOR_ALLOWED_NETWORKS`.
- Общая авторизация Vault и проверка ротации по зарегистрированным драйверам; прежние external IDs и PostgreSQL schema сохранены. UI показывает фактически исполняемые операции.
- Native regression, реальный локальный HTTPS test и расширенный PostgreSQL integration scenario. Живой PostgreSQL/Proxmox, Nuxt build и browser E2E требуют отдельного стенда.

## [0.4.0] — 2026-11-11 — Credentials Vault Stable Integration

- Реальная проверка **pending**-секрета Proxmox через уже реализованный TLS-verified connector: отдельный session/MFA/CSRF/RBAC HTTP маршрут, потребление одноразового grant, read-only discovery; без plaintext REST и без записи в Inventory.
- PostgreSQL миграция `0022_vault_validated_rotation.sql` сохраняет только безопасные сведения о прошедшем удалённую проверку credential/connector; proof действителен 10 минут и привязан к обоим optimistic revisions.
- Транзакционная блокировка активации стадии при отсутствии действительного proof хотя бы для одного активного Proxmox connector; другие типы остаются с явным внешним подтверждением. При активации и отмене proof удаляется.
- `/vault` показывает прогресс проверок и не позволяет активировать ожидающую версию без готовности; `/connectors` выполняет password+TOTP step-up, реальную read-only валидацию и обновляет статус.
- Новые native и расширенные PostgreSQL-интеграционные тесты: запрет произвольного client success, неприменение stale revision, single-use grant, safe transport result, отсутствие CMDB side effects, ETag и повторная проверка.
- **Ограничение:** В среде сборки нет PostgreSQL `pdo_pgsql`, Nuxt зависимостей и достоверных lock-файлов. Полный PostgreSQL roundtrip/production build/browser E2E необходимо выполнить на staging до promotion; тестовые сценарии не равны подтверждённому production release.

## [0.3.9] — 2026-11-11 — Credentials Vault Admin UI & E2E

- Реальная Nuxt страница `/vault`: workspace-specific safe metadata list с пагинацией; создание девяти типов credentials из backend профилей; изменение метаданных и active/disabled состояния, немедленная write-only замена секретов, двухфазная stage/activate/cancel ротация и архивирование. Ни существующий ciphertext, ни plaintext не выводятся в интерфейс.
- Все операции используют PHP session + CSRF, workspace owner/manager и отдельные RBAC permission checks на сервере; `If-Match` из реального ETag, отказ от silent retry при конфликте 412, обновление метаданных после успешной мутации.
- Новые вводимые secrets очищаются из volatile Vue state после попыток отправки/смены профиля, операции, workspace и страницы. На немедленную замену и активацию требуется явное подтверждение; встроенного reveal/plaintext endpoint нет.
- Реальный Playwright staging E2E: UI CRUD, typed profile, 412 conflict, disable/enable, rotation/cancel/activation/replacement, archive, отсутствие секрета в metadata REST, workspace isolation, отрицательный viewer-тест. Тесты используют disposable staging и не содержат моков API, выключены запись trace/video/screenshots.
- Интеграция навигации с `/connectors` и `/transfer`, версия Nuxt/API/CLI, release/static/native checks и документация. **В этом окружении Nuxt build и реальный Playwright/PostgreSQL E2E не запускались.** Отсутствующие lock-файлы не имитируются.

## [0.3.8] — 2026-11-11 — Encrypted Backup & Disaster Recovery (CLI execution)

- Операторские `backup:key:generate`, `backup:create`, `backup:verify`, `backup:restore` и реальные legacy CLI wrappers вместо `placeholder`.
- Потоковая резервная копия PostgreSQL custom-format (`pg_dump` через pipe), local storage, `.env` и настроенных Vault/App ключей в одном authenticated libsodium XChaCha20-Poly1305 secretstream; отдельный 0600 backup-key, без открытого SQL временного файла.
- AEAD-проверка всех фреймов и финального тега, SHA-256/размеры по файлам и SQL-дампу, защита от подмены/обрезки, path traversal и symlinks, bounded chunks; атомарное эксклюзивное опубликование архива после проверки.
- Offline восстановление после full preflight: только новая пустая PostgreSQL БД, новая директория файлов и приватная директория конфигурации; `pg_restore --single-transaction --exit-on-error`, SSH/HTTP endpoints не открываются; SQL-ошибки откатываются, а при неоднозначном COMMIT восстановленные файлы сохраняются для ручной проверки.
- Unit/native smoke и PostgreSQL CI live backup/restore integration (скрипт добавлен; в среде генерации без `pdo_pgsql`/PostgreSQL не выполнялся). Обновлены версия Nuxt/OpenAPI, release verifier и эксплуатационная инструкция.
- Границы: только PostgreSQL + LocalDisk, без S3 snapshot, PITR/WAL и автоматического failover; storage quiesce обеспечивает оператор. Нельзя объявлять полноценный production disaster recovery без внешнего restore drill.

## [0.3.7] — 2026-11-11 — Workspace / Inventory / Connector Bindings (production execution path)

- Вместо заглушки ProxmoxConnector — реальный TLS-verified API клиент для `/nodes` и `/cluster/resources?type=vm`, с проверкой форматов, ограничениями объёма и запретом redirects.
- Реальная цепочка Workspace → connector target → scoped Vault credential → Inventory credential binding → одноразовый MFA grant → server-side token consumption → remote discovery.
- `ConnectorRuntimeService` и защищённые POST `/inspect` / `/sync`; результат только в виде счётчиков, без сырого HTTP или секретов.
- Групповая атомарная синхронизация наблюдений через HistoryService в PostgreSQL: создаются/обновляются Inventory nodes, VMs и containers, применяются стабильные identity и provenance, ошибки откатывают batch.
- Nuxt UI позволяет прикрепить Inventory asset, привязать Vault credential и выдать отдельную Inventory привязку в той же транзакции, выполнить step-up и запуск реального API.
- Обновлены OpenAPI (включая исправление ошибочного уровня вложенности существующих connector paths), версия приложения, проверки и документация.
- Native smoke tests: 27 комплектов, включая новый Proxmox; проверен реальный TLS handshake к изолированному HTTPS стенду и отказ без доверенного CA. PostgreSQL live integration и frontend build/E2E в этой среде не запускались; другие provider runtimes остаются недоступными.

## [0.3.6] — 2026-11-11 — Workspace / Inventory / Connector Bindings

- Реальные PostgreSQL CRUD для workspace-scoped connector target configurations, статус, host/port, asset link, optimistic ETag, аудит.
- Реальные credential bindings для коннекторов: типизированные provider/purpose, FK, привязка к существующему активному Vault credential и запрет cross-workspace.
- Усилены старые Inventory bindings: типизированное назначение credential, PostgreSQL guard и отзыв одноразовых разрешений при отсоединении.
- Vault архивирование блокируется при любых живых Inventory или Connector references; ротация сохраняет UUID и связи.
- Добавлены session-only RBAC/CSRF API, Nuxt `/connectors`, OpenAPI 3.1.1, native smoke, isolated PostgreSQL integration, Playwright staging E2E.
- Connector remote execution и внешний secret consumption не объявляются реализованными; PostgreSQL/браузерный интеграционный прогон в среде сборки не подтверждён.

## [0.3.5] — 2026-11-11 — Credential Versioning & Rotation

- PostgreSQL-backed encrypted secret-version history (active/pending/retired/discarded), immutable credential identity and transactionally safe activation.
- `CredentialVersionService`: stage/activate/cancel, owner/manager workspace authorization, session/RBAC/CSRF, If-Match, redacted responses and audit.
- Existing Vault create/replace/archive now update version history in the same transaction; pre-existing encrypted records are backfilled without decrypting.
- `VaultCrypto::rewrap`: authenticated DEK-only key rotation; the data ciphertext and nonce remain unchanged.
- `VaultKeyRotation`: offline transaction rewraps active, disabled, archived and historical versions and atomically promotes the PostgreSQL verifier. Old processes cannot insert ciphertext with an inactive key.
- `vault:key:rotate --next-key-file=... --confirm-offline` requires an operator-controlled maintenance window and a separate private key file. After commit, switch VAULT_MASTER_KEY_FILE before restarting workers.
- New migration 0020, native smoke and isolated PostgreSQL integration; full server-side integration remains unverified in this environment.

## [0.3.4] — 2026-11-11 — Secure Access Control & Secret Consumption

- Реализован `SecretAccessService`: реальная PostgreSQL-авторизация одноразового использования секрета конкретным серверным адаптером; права `vault.credentials.use` не наследуются из `read`.
- Защита: активная серверная сессия, workspace owner/manager, существующая привязка credential к объекту и назначению, пароль и свежий неповторяемый TOTP, PostgreSQL rate limit (8/15 минут).
- Одноразовые разрешения живут 120 секунд, привязаны к session/user/workspace/asset/credential/purpose/version и атомарно погашаются до дешифрования. Отзыв или изменение credential инвалидирует старые разрешения.
- HTTP `POST /api/v1/vault/credentials/{id}/authorize-use` не возвращает plaintext; `consumeForAsset()` доступен только внутреннему PHP-коду с trusted callback. Audit успешного/отклонённого доступа и cleanup grant records.
- Добавлена миграция `0019_vault_secret_access.sql`, проверки негативных сценариев, PostgreSQL integration и OpenAPI.
- Production gate по-прежнему требует реальных PostgreSQL/Redis, PHP 8.4/8.5, Composer/npm и браузерного E2E; локальное прохождение smoke не заменяет их.

## [0.3.3] — 2026-11-11 — Credential Profiles & Validation

- Вместо заглушки CredentialProfile реализован исполняемый валидатор девяти типов credentials с точными обязательными и разрешёнными полями, проверкой SSH private key, SNMPv3 auth/privacy и Proxmox token ID.
- Существующие create/replace Vault действительно валидируют и зашифровывают полный типизированный payload. Старые строковые `generic_secret` и `api_token` сохраняют прежний формат.
- Добавлен сессионный RBAC-protected `GET /api/v1/vault/profiles` без выдачи секретов, обновлён OpenAPI 3.1.1.
- Новые native tests и реальные PostgreSQL-интеграционные сценарии для сохранения и замены типизированных credentials. Подключено к локальному release verification и GitHub Actions.
- Новых SQL-миграций нет; plaintext API, автоматическая проверка внешних учётных данных и ротация по-прежнему не реализованы.

## [0.3.2] — 2026-11-11 — Encrypted Credentials CRUD

- Реальный PostgreSQL lifecycle зашифрованных credentials: create, list/show metadata, update, replace, disable, archive.
- Все новые записи шифруются через VaultCrypto с отдельным master key; UUID/workspace/type являются AEAD контекстом.
- Добавлен Vault REST controller с session-only authentication, CSRF, workspace owner/manager, deny-by-default RBAC, ETag/If-Match.
- `0018_encrypted_credentials_crud.sql`: метаданные, версия, immutable crypto-context trigger и поддержка legacy-строк без перешифрования.
- CredentialBindingService запрещает произвольное присвоение legacy-credentials и cross-workspace привязки.
- Native smoke и изолированный PostgreSQL integration-test включены в GitHub Actions; подтверждение реального PostgreSQL требуется отдельно.
- Plaintext API, connector secret use, rotation и типизированные SSH/SNMP-профили не включены в 0.3.2.

## [0.3.1] — 2026-11-11 — Vault Cryptography & Master Key Management

- Реальный `VaultCrypto`: XChaCha20-Poly1305, отдельные DEK для каждого envelope, привязка UUID credential / workspace / type через AAD.
- Независимый `VAULT_MASTER_KEY` / приватный `VAULT_MASTER_KEY_FILE` (0600), без fallback на `APP_KEY`.
- Одноразовая регистрация verifier в PostgreSQL и криптографическая проверка ключа; DB-триггеры блокируют изменение verifier.
- Исполняемые CLI `vault:key:generate`, `vault:key:status`, `vault:init`, `vault:check`, `vault:probe` (транзакционный roundtrip с rollback).
- Native crypto-smoke, изолированный PostgreSQL-интеграционный тест и GitHub Actions job; plaintext API и ротация отложены до разграничения прав.
- В этой среде нет PostgreSQL / `pdo_pgsql`: реальная БД должна пройти integration в GitHub Actions или на отдельном тестовом стенде.

## [0.3.0] — 2026-11-10 — Inventory / CMDB Stable Integration

### Added
- Исполняемый read-only `CmdbIntegrity`: согласованная транзакция PostgreSQL, 14 межмодульных проверок, aggregate-only output, 5s statement timeout; глубокая проверка циклов.
- CLI `inventory:integrity [--json] [--deep]`, RBAC-protected `/api/v1/admin/cmdb-integrity`, панель диагностики в Nuxt.
- PostgreSQL-миграция `0016_cmdb_stability.sql`: provenance ручных изменений и запрет soft-delete ресурсов с активными IPAM-интерфейсами.
- Native tests для детектора инвариантов и порядка публикации import job; изолированный PostgreSQL integration и staging browser E2E, расширенный strict release-gate.

### Fixed
- Импорт публикует job после commit PostgreSQL и повторно использует долговечный UUID при сбоях Redis/PostgreSQL Queue.
- Недопустимые ошибки доступа больше не маскируются обработчиком отсутствия очереди.

### Validation limits
- Настоящий PostgreSQL/Redis integration, Composer/npm lockfiles, Nuxt build и browser E2E должны быть проверены на целевом стенде; локальные native tests не заменяют production-допуск.

## [0.2.9] — 2026-11-10 — Complete Inventory Admin UI & E2E

### Added
- Сквозная карточка Inventory asset с реальными данными IPAM, топологии, ревизий и привязок credentials.
- Контекстные ссылки workspace/asset между Inventory, IPAM, Topology, History, Transfer и Catalog без client-side хранения секретов.
- Два браузерных интеграционных сценария для disposable staging, включая проверку потери ответа при импорте.
- Реальный Node-контракт навигации, staging E2E preflight и отдельный GitHub Actions workflow.

### Changed
- Импорт повторно использует один Idempotency-Key при сетевом сбое и показывает progress работающего batch.
- Боковая навигация сохраняет workspace; CRUD Inventory ведёт в карточку объекта.
- Release gate требует явное разрешение работы browser E2E только с изолированным staging.
- OpenAPI и метаданные версии приведены к 0.2.9 (REST контракты не изменены).

### Validation limits
- Нельзя заявлять полностью подтверждённый browser E2E, Nuxt production build или реальный PostgreSQL integration в среде без registry/DB. Отсутствующие dependency lockfiles сохраняют strict gate закрытым.

## [0.2.8] — 2026-11-10 — Inventory Import / Export & Credential Bindings

- CSV/JSON parsing с ограничениями 512 КиБ / 200 строк; dry-run сверка реальной PostgreSQL без побочных действий.
- PostgreSQL durable import batches, idempotency key, queue worker, построчные результаты и checkpoints; повторная доставка через HistoryService Reconciliation.
- Workspace-scoped export CSV/JSON (до 500 записей), скрытие attributes/credentials, защита от spreadsheet formula injection.
- Credential reference scope/bind/unbind с FK, RBAC, membership, CSRF и аудитом без выдачи secret payload.
- PHP REST API, Nuxt `/transfer`, OpenAPI 3.1.1, миграция 0015, native и изолированный PostgreSQL integration-тест, GitHub Actions.
- Ограничение проверки: нет подтверждённого PostgreSQL 17/18 + Nuxt build + browser E2E в локальной среде.

## [0.2.7] — 2026-11-10 — Inventory History, Provenance & Reconciliation

- Рабочий append-only PostgreSQL журнал версий Inventory с триггерами, записью контекста actor/request_id и backfill baseline.
- Исторические снимки не сохраняют произвольное поле `attributes` и содержимое секретов; восстановление только разрешённых полей ручных объектов.
- Транзакционная обработка наблюдений источника `import` с повторной доставкой по event_key, отбраковкой старых наблюдений, полевым provenance и конфликтами ручных значений.
- Workspace RBAC, session-only/CSRF, optimistic If-Match, аудит, REST API и рабочая Nuxt-страница `/history`.
- SQL миграция 0014, smoke и отдельный интеграционный PostgreSQL-тест, GitHub Actions и GitHub Docs.
- Не подтверждено локально: реальный PostgreSQL/Redis, Composer/npm build, браузерный E2E; строгий production-gate остаётся обязательным.

## [0.2.6] — 2026-11-09 — Tags, Groups, Search & Filtering

- Рабочие PostgreSQL `inventory_tags`, `inventory_asset_tags`, `inventory_groups`, `inventory_group_assets`; сохранены старые UUID и JSONB-теги.
- Автоматическая синхронизация старых тегов и очистка групповых связей при переносе asset между workspaces.
- API CRUD каталога и управление составом групп с workspace RBAC, CSRF, ETag, аудитом и fail-closed проверками.
- PostgreSQL FTS + поиск по имени/external ID/IP, фасетные фильтры, сортировка и cursor pagination.
- Nuxt Catalog UI, расширенные фильтры Inventory, GitHub Actions integration и изолированные PostgreSQL тесты.
- Исправлена прежняя вложенность InventoryRelationship в OpenAPI components.schemas.
- Ограничение проверки: настоящая PostgreSQL и Nuxt E2E требуют запуска в целевом окружении.

## [0.2.5] — 2026-11-09 — Infrastructure Relationships & Topology

- Рабочие PostgreSQL CMDB-отношения `cluster_contains`, `hosts`, `depends_on`, `connected_to`: транзакции, workspace-scoped FKs, циклы и structural ownership constraints.
- REST CRUD `/api/v1/inventory/relationships` с RBAC, CSRF, ETag/If-Match и атомарным аудитом.
- GET `/api/v1/inventory/topology` собирает реальный граф из Assets/Relations и IPAM; bounded output и `truncated`.
- Nuxt `/topology` для просмотра, создания, изменения и удаления отношений; GitHub Actions и PostgreSQL integration сценарий.
- Доступ к soft-delete или cross-workspace transfer связанных активов теперь возвращает корректный 409 вместо PDO-ошибки.
- Отсутствие `pdo_pgsql`/сервера PostgreSQL и Nuxt dependencies в локальной среде не позволяет подтвердить полный интеграционный прогон.

## [0.2.3] — 2026-11-09

- Реальные PostgreSQL create/read/update/delete/restore Inventory с tenant authorization и атомарным audit.
- ETag/If-Match, триггер версии, нормализованная валидация пользовательских полей.
- Реальный Nuxt Inventory UI, OpenAPI 3.1.1 и миграция `0010_inventory_assets_crud.sql`.
- GitHub Actions CI и документация GitHub Docs (`docs/`).
- Native и подготовленный изолированный PostgreSQL интеграционный тест (его успешное выполнение требует работающей БД).

# Changelog

## [0.2.2] — Organizations, Workspaces & Ownership (2026-11-09)

- PostgreSQL миграция `0009`: organizations, workspaces, workspace_members, workspace/owner FK в inventory_assets; upgrade-safe перенос старых ресурсов в default workspace.
- Транзакционные `WorkspaceService` и `WorkspaceController`: CRUD метаданных организаций/пространств, membership, просмотр объектов, назначение владельца и межпространственный перенос в пределах организации.
- RBAC + membership isolation, CSRF, last-owner guard, owner-membership trigger, аудит. Пользователи без membership не получают доступ к чужим данным.
- Инсталлятор назначает первому администратору ownership default workspace, а существующим активным администраторам upgrade выдаёт membership.
- Nuxt `/workspaces`, новая навигация, OpenAPI 3.1.1, 49 native smoke assertions и изолированный PostgreSQL integration scenario.
- **Не подтверждено локально:** PostgreSQL/Redis integration, npm/Composer зависимости, Nuxt production build, browser E2E. Строгий production-gate не объявляется пройденным.


## [0.2.1] — Core Stabilization & Inventory Readiness (2026-11-09)

- Рабочий `InventoryReadiness`: real PostgreSQL audit колонок и агрегированных данных, нет выдачи hostname/IP/attributes в CLI.
- Транзакционная `0008_inventory_readiness.sql`: восемь check constraints `NOT VALID` и четыре индекса без изменения данных предыдущих релизов.
- CLI `inventory:preflight [--strict] [--json]` и `inventory:constraints [--apply]`: контроль данных и явная валидация существующих строк.
- Strict release-gate блокируется при невалидных данных, невалидированных ограничениях и неприменённых миграциях.
- Native PDO-double smoke, независимый PostgreSQL upgrade integration на изолированной схеме, миграционный rollback probe 0009, расширены GitHub CI и release verification.
- Синхронизированы VERSION, release.json, OpenAPI и Nuxt metadata; исходные миграции 0001–0007 не изменены.
- **Не подтверждены локально:** реальный PostgreSQL/Redis, Composer/npm dependency resolution, Nuxt production build, Playwright browser E2E. Lock-файлы намеренно не подделывались; production-gate должен оставаться закрытым без этих проверок.

## [0.2.0] — Production-oriented Core (2026-11-09)

- Единая SemVer 0.2.0 в ядре, release.json, Nuxt и OpenAPI; исправлен устаревший installer marker.
- Рабочий `release:check` со строгой проверкой runtime, приватной `.env`, версий,
  миграций/checksums, installed database marker, PostgreSQL 17+, Redis, queue, storage,
  TLS remote database и повторяемых зависимостей.
- `scripts/verify-release.php` исполняет native regression suites и в strict-режиме
  интеграцию PostgreSQL/Redis, PHPUnit, Nuxt typecheck/build и браузерный Playwright E2E.
- `scripts/smoke-http.php` проверяет настоящий удалённый HTTPS без выполнения изменений.
- Исправлена интеграционная PostgreSQL rollback-проба 0008 после 0007,
  тест установщика использует отдельную пустую тестовую базу.
- Добавлены GitHub CI integration job и script генерации настоящих dependency lockfiles.
- Локально проверены native smoke, PHP lint и Nuxt static. **Не проверены локально:**
  установка npm/composer зависимостей, Nuxt production build, живые PostgreSQL/Redis,
  внешний Nginx deployment и E2E. Строгий production gate без них не проходит.

## [0.1.9] — Admin UI & End-to-End Integration (2026-11-09)

- Настоящие страницы Nuxt 3: login/TOTP, operational dashboard, users/roles, sessions/API tokens, MFA, audit, diagnostics, jobs и scheduler.
- Session-only admin API с RBAC + CSRF; 4 новых permissions, миграция 0007 и default-deny для остальных ролей.
- Разрешено ставить только `runtime.diagnostics` и `storage.probe`; сохранённый job status доступен без payload/result/секретов.
- Single-origin Nginx TLS reverse proxy для Nuxt SSR и PHP-FPM, защищённые cookies, TypeScript composables и client route guard.
- Native admin smoke, подготовленный PostgreSQL integration test и Playwright E2E, документация развёртывания.
- Подтверждено локально: PHP lint, native smoke, статическая проверка интерфейса. **Не подтверждено:** Nuxt build и E2E на PostgreSQL/Redis, поскольку необходимые зависимости/сервисы недоступны в этой среде.

## [0.1.8] — Observability & Operational CLI (2026-11-09)

- Реальные public liveness (`/api/v1/live`) и readiness (`/api/v1/ready`), Runtime-only `/health` сохранён.
- PostgreSQL/Redis/queue/scheduler/storage diagnostics; недоступные зависимости fail closed, без утечки секретов.
- Prometheus HTTP histogram/counters, worker outcome counters и dependency gauges, bounded labels и persistent 0600 file-lock store.
- Opt-in, token-protected `/api/v1/metrics` (text/plain), HTTPS-only в production.
- Opt-in OpenTelemetry OTLP/HTTP JSON для HTTP и queue, без пользовательских URL, payload и токенов.
- CLI health:live, health:ready, doctor:deep, system:report, metrics:render, queue:stats, scheduler:stats, security:prune, openapi:lint с реальными exit codes.
- Замена placeholder entrypoints, конфигурация, OpenAPI 3.1.1, Wiki, пример Prometheus alerts, native observability smoke.
- Локально проверены метрики, HTTP-скрейп, трассы через HTTP fixture и регрессии. Продуктовые PostgreSQL/Redis/S3-интеграции здесь не запускались.


## [0.1.7] — Cache, Queue, Scheduler & Storage (2026-11-09)

- Реальный Redis client (RESP2, AUTH/ACL, TLS, binary safety), TTL cache с атомарным INCRBY.
- Реальные Redis (Lua atomic claims) и PostgreSQL (SKIP LOCKED) queues: idempotent enqueue, lease token fencing, retries, failed/retry, stored results, retention prune.
- Allowlisted JobWorker: `runtime.diagnostics`, `storage.probe`, `queue.prune`; отказ от исполнения пользовательских команд и кода.
- PostgreSQL scheduler с 5-field cron, DST/timezone handling, SKIP LOCKED, транзакционным outbox и устойчивой повторной отправкой.
- LocalDisk с атомарной записью, symlink/traversal guards; S3-compatible SigV4 HTTPS GET/PUT/HEAD/DELETE, 16 MiB limit.
- CLI для cache, queue, scheduler и storage; `0006_queue_scheduler.sql`, environment options, Wiki и native infrastructure smoke.
- Автоматизированно проверены LocalDisk, cron, Redis RESP2 fixture, S3 SigV4 HTTP mock, worker allowlist; **не** подтверждён реальный Redis/PG интеграционный прогон (сервисы отсутствуют в среде).
- Не заявлены: RabbitMQ, S3 multipart upload, произвольное выполнение shell задач, production-ready deployment.

## [0.1.6] — RBAC, Security & Audit (2026-11-09)

- PostgreSQL migration `0005_security_audit.sql`: актуальные permission grants для administrator, MFA/recovery/limiter/webhook tables, append-only audit trigger.
- Ролевые и пользовательские операции с принудительной проверкой прав, anti-escalation checks, запретом самоотключения и удаления последнего администратора.
- Полноценный RFC 6238 TOTP, XChaCha20-Poly1305 secret storage, single-use recovery codes и защита от повторного TOTP counter. Логин/сессии/токены поддерживают активную MFA; старые сессии и токены отзываются при включении.
- Signed webhook inbox: HMAC-SHA256, пяти минутное временное окно, PostgreSQL uniqueness replay protection, ограничения размера и rate limit. Входящие события сохраняются, **не исполняются**.
- Аудит событий управления и отказов, metadata allowlist; `audit_log` запрещает UPDATE/DELETE на уровне БД.
- Доработаны CSRF, application security headers, scope checks; добавлены native security smoke tests, отдельный PostgreSQL integration test и OpenAPI 3.1.1.
- Не проверено здесь: реальные транзакции на PostgreSQL 17/18 (в среде отсутствуют `pdo_pgsql` и сервер PostgreSQL). Следующие задачи: queue/scheduler/cache/storage в 0.1.7.

## [0.1.5] — Authentication & API Tokens (2026-11-09)

### Added
- Сессионная аутентификация: Argon2id, PostgreSQL sessions, уникальные 256-битные секреты, HttpOnly/SameSite=Strict/Secure cookie, индивидуальное и массовое завершение сессий.
- Работающее API: login, logout, me, CSRF, смена пароля, получение и отзыв собственных сессий/API-токенов.
- API bearer tokens с хранением только SHA-256, expiration/revocation, read-only scopes; токен возвращается ровно один раз.
- DB-based throttle неуспешных входов, защищённый Origin/CSRF, проверка активного пользователя, атомарное отозвание токенов и audit events.
- PostgreSQL migration 0004, native authentication tests и отдельный PostgreSQL integration scenario; OpenAPI 3.1.1 актуализирован.

### Security
- Привилегированные инфраструктурные действия остаются отключены до RBAC; API-токены не могут выполнять password/session/token mutations.
- Для учётных записей с `two_factor_enabled=true` password-only login заблокирован до реализации 2FA в 0.1.6.

### Known limitations
- В текущей среде нет pdo_pgsql/PostgreSQL, поэтому реальная интеграция с БД и полный E2E login не были проверены.
- Полноценные RBAC/2FA, глобальный rate limiting и Admin UI запланированы отдельно.

## [0.1.4] — Installer & Initial Setup (2026-11-09)

### Added
- CLI installer with real PostgreSQL schema creation, administrator provisioning (Argon2id), administrator role, audit event.
- Database-backed singleton installation state in `0003_installation_state.sql`, advisory-locked initial provisioning transaction.
- Web Installer at `/install` (HTTPS / local-only HTTP), one-time server-issued setup token and session CSRF.
- Atomic `.env` writer with 0600 permissions; cryptographically random APP_KEY generation.
- Installation status, preflight, recovery of local marker from committed DB state.
- Installer smoke and isolated PostgreSQL integration test; safer Nginx PHP front-controller config.

### Notes
- Actual PostgreSQL 17/18 integration needs `ext-pdo_pgsql` and a disposable test database.
- Authentication/login UI not yet available; creating an administrator record does not imply completed auth.


## [0.1.3] — Database & Migration Engine (2026-11-09)

### Added
- Настоящие PostgreSQL PDO connections, транзакции/savepoints и безопасный DSN builder.
- Атомарное выполнение SQL-миграций под PostgreSQL advisory lock; SHA-256 journal, контроль истории, dry-run.
- SQL statement parser с поддержкой PL/pgSQL dollar quoting и вложенных комментариев.
- CLI database:check, migrate, migrate:status, migrate:pending, migrate:validate и совместимые standalone entrypoints.
- Миграция role/permission associations и индексов; native database smoke-tests и изолированный PostgreSQL integration test.

### Security
- Предотвращение незаметного изменения/пропажи применённых миграций.
- Запрет незадекларированного baseline и out-of-order SQL; запрет миграций MySQL до достижения parity.

### Known limitations
- PostgreSQL integration test требует отдельного реального PostgreSQL 17/18 и ext-pdo_pgsql; CI без DB не подтверждает integration.
- Отсутствует Composer lockfile; дополнительные API/аутентификация не публикуются.

## 0.1.2 — HTTP Kernel & REST API (2026-11-09)

- Работающий router, middleware pipeline, динамические параметры пути, HEAD/OPTIONS/405 и консистентные problem+json ответы.
- Реальные endpoints `/api/v1/health` (проверка runtime readiness) и `/api/v1/system` (публичные метаданные); незавершённые endpoints не публикуются.
- Symfony HttpFoundation request/response adapter при наличии пакета; native fallback для самостоятельной диагностики без Composer.
- Ограничение входного тела до 1 МиБ, строгий JSON parser/validator, защищённые HTTP-заголовки, request ID, структурированные access logs.
- Native HTTP smoke и PHPUnit feature tests; OpenAPI 3.1.1 отражает только реально существующие API-операции.


Формат основан на Keep a Changelog, версия проекта следует SemVer.

## [0.1.1] - 2026-11-09

### Added
- Исполняемый PHP bootstrap и жизненный цикл приложения (boot/handle/terminate).
- Dotenv loader с приоритетом process environment и типизированными значениями.
- Ленивая конфигурация по вложенным ключам с кешированием и защитой путей.
- DI: instance, singleton, transient, alias, autowire, обнаружение циклов.
- JSONL runtime logging с редактированием секретов и обработкой ошибок.
- HTTP runtime: root JSON, 404, 405, 503, request ID, HEAD support.
- CLI: version, about, config:get, doctor, config:check, self:test с реальными exit codes.
- Native smoke tests, PHPUnit runtime tests, GitHub CI, документация запуска.

### Changed
- Неисполняемые команды `migrate`, `queue:work` и другие завершаются кодом 3 вместо ложного успеха.
- Не реализованный установщик явно сообщает о недоступности.
- `.env.example` больше не содержит фиктивных ключей/паролей.

### Known limitations
- HTTP `/api/v1/*`, auth, БД, установка, очереди и коннекторы — не реализованы в 0.1.1.
- `composer.lock` не генерировался без Composer/доступа к репозиториям; перед воспроизводимой поставкой его нужно создать и проверить.

## [0.1.0] - 2026-06-15

### Added
- Начальный skeleton CajeerServers.
- README, ROADMAP, SECURITY, CONTRIBUTING, CODE_OF_CONDUCT.
- OpenAPI 3.1.1 skeleton.
- PHP backend core skeleton.
- Nuxt/Vue admin skeleton.
- Inventory, connectors, collectors, scripts, sync engine и action dispatcher placeholders.
- PostgreSQL/MySQL migration skeleton.

## 0.2.4 — Network Inventory & IPAM

- Добавлены реальные PostgreSQL CIDR/INET/IPAM таблицы и транзакционные операции управления подсетями, интерфейсами и IP-резервациями.
- Введены workspace-scoped уникальность адресов, запрет перекрывающихся подсетей, FK, триггеры проверки диапазона IP и активного asset, ETag/If-Match и аудит.
- REST API `/api/v1/ipam/*`, Nuxt страница `/ipam` и отдельные `inventory.network.read/manage` права.
- Добавлены native и изолированный PostgreSQL integration tests, GitHub Actions и документация GitHub Docs.
- Legacy `inventory_assets.ip_addresses` сохраняется и не переписывается автоматически.
