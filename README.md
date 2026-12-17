## Версия 1.0.5 — SkiF4er ID Account Linking & Registration

Реальная привязка из профиля с повторным паролем/MFA и browser-bound OIDC callback, отзыв привязки с каскадным завершением внешних сессий, условная регистрация по криптографически подтверждённому `email_verified=true` без фиктивного локального пароля, прав и автоматического объединения пользователей. Миграция `0068`, offline upgrade 1.0.4 → 1.0.5. [Установка и безопасность](docs/SkiF4er-Account-Linking-Registration-1.0.5.md).

# CajeerServers

**CajeerServers** — русскоязычная self-hosted веб-оболочка для наблюдения и управления инфраструктурой. Это **не ОС**, не прошивка и не замена Proxmox/VMmanager. В 0.4.0 добавлена реальная серверная проверка ожидающей версии Credentials Vault через Proxmox с MFA и блокировкой активации без proof; в 0.3.9 добавлена работающая админ-панель Credentials Vault с browser E2E для изолированного staging; в 0.3.8 добавлены шифрованные CLI-backups и offline recovery; в 0.3.7 реализована read-only интеграция Proxmox VE через HTTPS; в 0.4.4 добавлена read-only интеграция VMmanager 6; в 0.4.5 добавлены рабочие SSH и WinRM драйверы; в 0.4.6 добавлены SNMP и постоянный Connector Health; custom поддерживается через доверенный PHP SDK.

## Версия 1.1.0 — Additional Auth: SkiF4er ID

Выпуск включает действующий OIDC-вход, локальную MFA, привязку и регистрацию, отзыв SSO-сессий и Identity Administration из версий 1.0.2–1.0.9. Завершена поддержка offline upgrade 1.0.9 → 1.1.0, подписанной stable-дистрибуции, проверки целостности развёрнутого кандидата и настоящей SkiF4er ID приёмки. **Исходный канал остаётся development**, пока независимый оператор не пройдёт PostgreSQL/Redis/E2E, DR, capacity, 72-часовой soak и не подпишет stable approval. [Инструкция по выпуску](docs/SkiF4er-Stable-Release-1.1.0.md).

## Версия 1.0.4 — SkiF4er ID Login

Рабочий браузерный OIDC login: проверенный HTTPS/PKCE callback, одноразовая cookie-сессия, автоматическая выдача PostgreSQL-сессии для привязанного пользователя без MFA и отдельная локальная TOTP/recovery форма с зашифрованным ticket и ограничением попыток для MFA-аккаунтов. Операторская `skif4er:link` позволяет подготовить проверенную привязку без автосопоставления email. Маршруты `/api/v1/auth/skif4er/*`, миграция `0067`, offline upgrade 1.0.3 → 1.0.4. [Установка и тестирование](docs/SkiF4er-ID-Login-1.0.4.md). Самостоятельная привязка реализована в 1.0.5.

## Версия 1.0.3 — SkiF4er ID Provider

Реальный OIDC discovery/JWKS через TLS, Authorization Code + PKCE S256, защищённый одноразовый PostgreSQL state, обмен кода и проверка RSA ID Token с nonce/issuer/audience. Команда `php bin/cajeer skif4er:doctor --json` проверяет настроенного провайдера без фиктивных ответов. Миграция `0066`, offline upgrade 1.0.2 → 1.0.3. Публичный login UI/маршрут не включены до 1.0.4. [Инструкция](docs/SkiF4er-ID-Provider-1.0.3.md).

## Версия 1.0.2 — Authentication Core Refactoring

Единая выдача локальных и внешних PostgreSQL-сессий, локальная MFA, атомарное погашение проверенного внешнего подтверждения, источник и уровень аутентификации в сессиях, защита от гонки счётчиков входа. Миграция `0065` сохраняет старые сессии; offline upgrade 1.0.1 → 1.0.2. Публичный вход SkiF4er ID не включён: реальный OIDC-провайдер и callback — следующие этапы. [Инструкция](docs/Authentication-Core-Refactoring-1.0.2.md).

## Версия 1.0.1 — Stable Core Acceptance

Offline upgrade 1.0.0 → 1.0.1, проверка реального storage/Vault round-trip, изолированные PostgreSQL сценарии и отчёт strict acceptance с результатом каждого шага. Все 64 миграции сохранены. Исходный канал `development` до полной фактической приёмки; stable distribution требует подписанного approval. [Приёмка и обновление](docs/Stable-Core-Acceptance-1.0.1.md).

## Версия 1.0.0 — Stable Core Release

Заморозка scope ядра, изоляция локального хранилища, offline upgrade 0.9.9 → 1.0.0, безопасная распаковка и подписанная публикация неизменённой принятой сборки. [Инструкция](docs/Stable-Core-Release-1.0.0.md).

## Версия 0.9.9 — Stable Core Release Candidate

Заморозка функциональности, проверяемый архив исходников и сборки, CycloneDX inventory зависимостей, идентификатор staging-кандидата и строгая приёмка с 72-часовым soak. Без новой миграции. Канал development до фактической приёмки. [Инструкция](docs/Stable-Core-Release-Candidate-0.9.9.md).

## Версия 0.9.8 — Full Platform Integration & E2E

Стабильный CSRF для параллельных запросов, сквозной HTTP/PostgreSQL/TLS/DR сценарий и строгая проверка всех браузерных E2E. Без новой миграции. [Инструкция](docs/Full-Platform-Integration-E2E-0.9.8.md).

## Версия 0.9.7 — Production Operations & Disaster Recovery

Managed encrypted backup, drain, off-site verification, retention, recovery drill, эксплуатационные метрики и alert rules, systemd backup timer и production SSR/FPM. Без новой миграции. [Инструкция](docs/Production-Operations-DR-0.9.7.md).

## Версия 0.9.6 — Performance & Scalability

Inventory keyset pagination без обязательного COUNT, пакетная запись событий, оптимизация метрик и индексы PostgreSQL. Нагрузочные инструменты PostgreSQL/HTTP, измерение p50/p95/p99. Миграция 0064. [Инструкция](docs/Performance-Scalability-0.9.6.md).

## Версия 0.9.5 — Runtime Reliability & Recovery

Lease renewal и fencing для PostgreSQL/Redis, watchdog и graceful worker drain, checkpoint импорта, независимый retry Scheduler outbox, восстановление неизвестного remote action без повторного POST. Миграция 0063. [Инструкция](docs/Runtime-Reliability-Recovery-0.9.5.md).

## Версия 0.9.4 — Database & Data Integrity

Миграция 0062 защищает IPAM от пересечения CIDR, атомарный импорт — от рассогласования прогресса, а история и provenance сохраняются при override и переносе активов. Добавлена диагностика и безопасное исправление отсутствующей provenance ручных активов. [Инструкция](docs/Database-Data-Integrity-0.9.4.md).

## Версия 0.9.3 — Security & Access Control Hardening

Согласованы 58 разрешений RBAC; постоянный отзыв Vault и connector grants при утрате полномочий, изоляция чувствительных сборов и истории, защита MFA, ключей, endpoint policy и логов. Миграция 0061 отзывает старые grants и останавливает планы — требуется свежая авторизация. [Инструкция](docs/Security-Access-Control-Hardening-0.9.3.md).

## Версия 0.9.2 — Installation, Upgrade & Migration Stability

Offline upgrade с проверкой исходного релиза, режима обслуживания, зашифрованного backup, атомарных миграций и post-upgrade readiness. Возобновление по журналу; безопасное восстановление в отдельную БД. [Инструкция](docs/Installation-Upgrade-Migration-0.9.2.md).

## Версия 0.9.1 — Reproducible Build & Dependency Stability

Зафиксированный SDK lock, hash-locked SSH wheels для Linux x86-64 / Python 3.12, строгая установка и проверка зависимостей, PHPUnit, Nuxt SSR smoke и сборочный отчёт. Composer и Admin lock требуют сетевого разрешения; до их фиксации полная сборка намеренно блокируется. [Инструкция](docs/Reproducible-Build-0.9.1.md).

## Версия 0.9.0 — OS / Network Connectors Stable

Стабилизация SSH, WinRM, SNMPv3 и RouterOS: корректное завершение чтения, строгая корреляция SOAP, валидные метрики, целостный export и единый live-acceptance CLI. [Документация и команды приёмки](docs/OS-Network-Connectors-Stable-0.9.0.md).

## Версия 0.8.9 — OS / Network Admin UI & E2E

Самостоятельный центр Linux / Windows / SNMP / RouterOS с точным Dashboard подключений, карточками устройств, событиями, метриками, топологией, планами и резервными копиями. Сквозные сценарии staging и TLS-интеграция. [Документация](docs/OS-Network-Admin-UI-E2E-0.8.9.md).

## Версия 0.8.8 — Network Configuration Backup

Нативный экспорт конфигураций RouterOS 7, зашифрованная история версий, сравнение изменений, скачивание `.rsc` с проверкой SHA-256, ручные и плановые сборы. [Документация](docs/Network-Configuration-Backup-0.8.8.md).

## Версия 0.8.7 — Syslog & System Events

Syslog TLS/TCP/UDP, защищённое хранение и поиск событий, инкрементальные Linux journal и Windows Event Log. [Документация](docs/Syslog-System-Events-0.8.7.md).

## Версия 0.8.6 — Network Topology & IPAM

Наблюдаемая топология SSH/WinRM/SNMP/RouterOS/PVE/VMmanager, подтверждённые LLDP-связи, подсети и безопасный аддитивный IPAM reconciliation. [Документация](docs/Network-Topology-IPAM-0.8.6.md).

## Версия 0.8.5 — RouterOS API Integration

Рабочий RouterOS 7 REST-коннектор: TLS pinning, Vault, inventory, сети, маршруты, firewall metadata и метрики. См. [документацию](docs/RouterOS-API-Integration-0.8.5.md).

## Версия 0.8.4 — Advanced SNMP Discovery

Три исполняемых SNMPv3 сборщика (`snmp.device`, `snmp.interfaces`, `snmp.topology`), ENTITY/IF/IP/Q-BRIDGE/LLDP, пакетный GETNEXT и независимые снимки. Миграция 0056. [Документация](docs/Advanced-SNMP-Discovery-0.8.4.md).

## Версия 0.8.3 — Windows Discovery

Шесть исполняемых WinRM/CIM сборщиков Windows: система, программы, службы, диски, сеть и установленные QFE/признаки перезагрузки. Защищённый TLS, независимые снимки, история, Admin UI и SDK. Миграция 0055. [Документация](docs/Windows-Discovery-0.8.3.md).

## Версия 0.8.2 — Debian / Ubuntu Discovery

Пять исполняемых SSH-сборщиков (`ssh.system`, `ssh.software`, `ssh.services`, `ssh.storage`, `ssh.network`) с подробным inventory Debian/Ubuntu, профилем доверия, текущими снимками и историей, поиском в Admin UI. Миграция 0054. Существующие `ssh.inventory` Sync и `ssh.metrics` сохранены. См. [Debian / Ubuntu Discovery](docs/Debian-Ubuntu-Discovery-0.8.2.md).

## Версия 0.8.1 — OS / Network Connection Profiles

Индивидуальные SSH/WinRM/SNMP профили доверия, pinning SSH ключа и TLS сертификата, проверка идентичности хоста и SNMP engine, обязательный режим, MFA и ротация через существующий Vault/runtime. [Документация](docs/OS-Network-Connection-Profiles-0.8.1.md).

## Версия 0.8.0 — VMmanager Integration Stable

Стабилизация VMmanager 6: серверная проверка полного guest inventory, строгая корреляция Consul-задач, исполняемая live acceptance и обязательная проверка VMmanager в strict release gate. Канал development до успешной приёмки. [Документация](docs/VMmanager-Integration-Stable-0.8.0.md).

## Версия 0.7.9 — VMmanager Admin UI & E2E

Специализированная панель `/vmmanager`, Sync Dashboard, переход к конкретному гостю, реальные discovery и actions, обязательный браузерный E2E. [Документация](docs/VMmanager-Admin-UI-E2E-0.7.9.md).

## Версия 0.7.8 — Safe Action Dispatcher

VMmanager: безопасный start/stop/reboot KVM/LXD, MFA/Vault, TLS pinning, durable intent, Consul task reconciliation и проверка живого состояния. [Документация](docs/VMmanager-Safe-Actions-0.7.8.md).

## Версия 0.7.7 — Task History & Events

VMmanager: `vmmanager.tasks`, инкрементальная история задач, повторная проверка активных задач, события и PostgreSQL. [Документация](docs/VMmanager-Task-History-0.7.7.md).

## Версия 0.7.4 — VM & Container Inventory

VMmanager: `vmmanager.guests`, конфигурация KVM/LXD, ресурсы CPU/RAM/HDD, диски, интерфейсы, IP, ОС, размещение, Inspect/Sync, история и Admin UI. [Документация](docs/VMmanager-Guest-Inventory-0.7.4.md).

## Версия 0.7.3 — Cluster & Server Discovery

VMmanager: рабочий коллектор `vmmanager.cluster`, кластеры KVM/LXD, физические узлы, CPU, RAM, storage, состояние и связи с Inventory. [Документация](docs/VMmanager-Cluster-Discovery-0.7.3.md).

## Версия 0.7.2 — API Authentication & Capabilities

VMmanager: проверка credentials через `auth/v4/whoami`, единый клиент `vm/v3` и `ip/v3`, ограниченные проверки возможностей чтения, срок действия токена в Vault и защита inventory при ограниченных правах. [Документация](docs/VMmanager-API-Authentication-0.7.2.md).

## Версия 0.7.1 — VMmanager Connection Profile

Профиль VMmanager 6 с TLS leaf SHA-256, проверкой опорного узла и обязательным режимом. [Документация](docs/VMmanager-Connection-Profile-0.7.1.md).

## Версия 0.7.0 — Proxmox Integration Stable

Стабилизация PVE/PBS: исправление сверки всех 14 действий, повторная проверка неизвестных UPID, защита терминальных результатов, распределение бюджета PBS и исполняемая read-only приёмка настоящих PVE/PBS. Канал development до прохождения строгого release gate. [Документация](docs/Proxmox-Integration-Stable-0.7.0.md).

## Версия 0.6.9 — Proxmox Admin UI & E2E

Специализированная панель `/proxmox`: Workspace, PVE/PBS, узлы, VM/LXC, storage/network, UPID, снимки, консоль и планы сбора. Реальные существующие API и Safe Action Dispatcher, фокус на конкретном синхронизированном госте. Изолированный browser E2E с TLS-fixture PVE/PBS. [Документация](docs/Proxmox-Admin-UI-E2E-0.6.9.md).

## Версия 0.6.8 — Backup Server Integration

Рабочий PBS 3/4 connector `pbs` и collector `pbs.backups`: datastores, namespaces, backup groups/snapshots, sync/verify/prune/GC jobs через проверенный HTTPS и Vault. Current state, история запусков, Admin UI и SDK. [Документация](docs/Proxmox-Backup-Server-0.6.8.md).

## Версия 0.6.7 — Snapshots & Console Access

Живой список снимков QEMU/LXC, создание, удаление и rollback через Safe Action Dispatcher; ревизии снимков, durable intent, UPID и нативная noVNC/xterm.js консоль без передачи API-токена. [Документация](docs/Proxmox-Snapshots-Console-0.6.7.md).

## Версия 0.6.6 — Safe Action Dispatcher

Управление QEMU/LXC: start, shutdown, stop, reboot через проверенный PVE профиль, MFA, durable intent и UPID. [Документация](docs/Proxmox-Safe-Actions-0.6.6.md).

## Версия 0.6.5 — Task History & Events

Рабочий `proxmox.tasks` (Inspect): инкрементальный архив UPID, активные задачи, проверка завершения, дедупликация событий, сохранение прогресса и история по Workspace. [Документация](docs/Proxmox-Task-History-0.6.5.md).

## Версия 0.6.4 — Storage & Network Discovery

Рабочий `proxmox.storage-network` для PVE 8/9: конфигурация storage, ёмкость и volumes по узлам, bridges/bonds/VLAN/OVS/SDN, связи VM/LXC с дисками и сетевыми интерфейсами. Сбор через проверенный TLS-профиль и Vault, сохранение current/history, частичная видимость, Admin UI и SDK. Документация: [Proxmox Storage & Network Discovery](docs/Proxmox-Storage-Network-0.6.4.md).

## Версия 0.6.3 — VM & LXC Inventory

Рабочий `proxmox.guests`: расширенный сбор QEMU/LXC config и status, CPU/RAM, диски, NIC, VLAN, pool/template, частичные снимки, текущие и исторические данные, защита от смены известной идентичности VMID. Документация: [Proxmox Guest Inventory](docs/Proxmox-Guest-Inventory-0.6.3.md).

## Версия 0.6.2 — Cluster & Node Discovery

Рабочий `proxmox.cluster`: кластеры, quorum, физические узлы, CPU/RAM/swap/rootfs, частичные снимки, текущие и исторические характеристики, синхронизация Inventory и Admin UI. [Документация](docs/Proxmox-Cluster-Discovery-0.6.2.md).

## Версия 0.6.1 — Connection Profiles & API Client

Профили PVE с TLS certificate pinning, проверкой идентичности кластера, общим API-клиентом, read-only failover и диагностикой версии/прав. [Документация и обновление](docs/Proxmox-Connection-Profiles-0.6.1.md).

## Версия 0.6.0 — Data Collection Layer Stable

Стабилизация исполняемого Data Collection Layer: точность числовых данных, переносимый JSON-импорт, retention истории скриптов, проверка целостности артефактов, диагностика `collection:doctor` и сборка из проверенных lock-файлов. [Обновление и release gate](docs/Data-Collection-Stable-0.6.0.md). Канал `development` сохраняется до полного интеграционного прогона.

## Версия 0.5.9 — Data Collection Admin UI & E2E

Единый центр `/collections`, управление планами и метриками, импорт/экспорт, навигация Workspace, контроль SHA-256 и браузерный сценарий на реальном staging. [Документация](docs/Data-Collection-Admin-0.5.9.md).

## Версия 0.5.8 — Exporters, Manual Import & Data SDK

Рабочий JSON/CSV/OpenMetrics export, фоновые задания, ручной импорт через durable inbox, защищённое скачивание, подписанная HTTPS-доставка и расширяемый PHP/TypeScript Data SDK. [Документация](docs/Data-Exchange-0.5.8.md).

## Версия 0.5.7 — Webhook & Event Data Ingestion

Подписанный приём внешних метрик, событий и наблюдений, durable inbox, дедупликация, асинхронный worker, история, redrive и retention. [Документация](docs/Data-Ingestion-0.5.7.md).

## Версия 0.5.6 — Metrics Scraping & Time-Series Storage

HTTPS Prometheus scraping, метрики Proxmox, Linux/Windows и SNMP, состояние VMmanager, PostgreSQL time series, range queries, агрегации и retention. [Документация](docs/Metrics-Scraping-0.5.6.md).

## Версия 0.5.4 — Output Parsers & Data Normalization

Подписываемый выбор JSON/CSV/key-value/Prometheus-парсера, нормализация observations/metrics/events, проверка образца без исполнения и безопасная передача результатов в Inventory Import. [Документация](docs/Output-Parsers-0.5.4.md).

## Версия 0.5.3 — Secure Script Execution & Dry Run

Изолированное исполнение утверждённых скриптов, dry-run, одноразовые задания и история. [Документация](docs/Secure-Script-Execution-0.5.3.md).

## Версия 0.5.1 — Collector Runtime & Registry

Именованные коллекторы пяти драйверов, сохранение нормализованных снимков, синхронизация Inventory через существующие Vault grants и Worker, CLI/API/SDK и Admin UI. [Документация и обновление](docs/Collector-Runtime-0.5.1.md).

## Версия 0.5.0 — Connector Framework Stable

Пять встроенных драйверов, безопасное фоновое исполнение, Discovery, Vault, webhook и power actions, SDK v1. [Стабилизация, обновление и release gate](docs/Connector-Framework-Stable-0.5.0.md).

## Версия 0.4.8 — Connector Actions & Extension SDK

Подтверждённые через MFA действия Proxmox, durable action ledger, проверка UPID, рабочие PHP и TypeScript SDK. [Документация](docs/Connector-Actions-SDK-0.4.8.md).

## Версия 0.4.7 — Connector Webhooks, Events & Signed Payloads

Подписанные события Cajeer v1, индивидуальные ключи источников в Vault, атомарный inbox/queue, авторитетная синхронизация, дедупликация, dead-letter и redrive. [Настройка и протокол](docs/Connector-Events-0.4.7.md).

## Версия 0.4.6 — SNMP & Connector Health

Рабочий SNMPv3 authPriv (SHA-256/SHA-512 + AES128), SNMPv2c только по явному разрешению, обнаружение сетевых устройств, интерфейсов и IP через общий runtime. Сохранённые health-статусы, периодические проверки, circuit breaker и Prometheus. [Установка, эксплуатация и тесты](docs/SNMP-Connector-Health-0.4.6.md).

## Версия 0.4.5 — SSH & WinRM Connectors

Рабочие read-only драйверы Linux SSH и Windows WinRM через общий Registry, Vault, Queue, Scheduler и Reconciliation. SSH с проверкой known_hosts и password/private key; WinRM Basic только через TLS с проверкой сертификата. ОС, CPU, RAM, диски и интерфейсы сохраняются в Inventory (`attributes.host_hardware`) без перезаписи ручных данных. Требуются Python и Paramiko для SSH, а на Windows — настроенный HTTPS listener. [Установка, безопасность, тесты](docs/SSH-WinRM-Connectors-0.4.5.md).

## Версия 0.4.4 — HTTP Connector & VMmanager Integration

Второй рабочий драйвер VMmanager 6 (API v3, Hosting/Infrastructure, KVM/LXD): HTTPS token auth, health, пагинированный discovery, inspect/sync, Vault pending rotation, service grants и Scheduler. Оба драйвера используют один защищённый transport, общий Reconciliation Engine и существующие маршруты. [Установка, безопасность, API и тесты](docs/HTTP-VMmanager-Integration-0.4.4.md).

## Версия 0.4.3 — Discovery, Sync & Reconciliation

Единая синхронизация ручных и фоновых запусков: stable external ID → Inventory UUID, preview, полные/частичные snapshots, provenance, явные решения неоднозначных имён, grace period и generation fencing. Отсутствие ресурса не удаляет asset и не меняет operational status. Миграция 0024 сохраняет прежние UUID. [Установка, API, ограничения и тестирование](docs/Discovery-Sync-Reconciliation-0.4.3.md).

## Версия 0.4.2 — Connector Execution & Secure Service Grants

Фоновые inspect/sync/health выполняются через выделенную PostgreSQL очередь `connectors`. MFA-делегирование привязано к версии credential, версии target, Workspace, asset и операции; worker не требует активной сессии и не хранит plaintext. Scheduler ставит периодические задачи, worker проверяет отзыв и состояние перед записью Inventory. [Установка, CLI, REST и диагностика](docs/Connector-Execution-0.4.2.md).

## Версия 0.4.1 — Unified Connector Runtime & Registry

Proxmox работает через общий Registry, типизированные контексты и результаты, реальную проверку capabilities, общий HTTPS transport и Vault authorization. Существующие inspect/sync/validate-rotation сохранены, добавлены список исполняемых драйверов и read-only health. В production обязательно задайте `CONNECTOR_ALLOWED_NETWORKS` перед первым удалённым вызовом. [Обновление, безопасность и тесты](docs/Unified-Connector-Runtime-0.4.1.md).

## Версия 0.4.0 — Credentials Vault Stable Integration

Активация ожидающей версии Vault, привязанной к активному Proxmox Connector, теперь требует проверенного удалённого HTTPS-подключения новым секретом (серверный MFA grant, read-only discovery, привязанная к ETag краткоживущая PostgreSQL proof-запись, повторная проверка состояния перед COMMIT). `/connectors` позволяет проверить новую версию, `/vault` отображает статус и блокирует неподтверждённую активацию. Прямое раскрытие секрета из REST отсутствует. [Инструкция и ограничения](docs/Credentials-Vault-Stable-Integration-0.4.0.md).

## Версия 0.3.9 — Credentials Vault Admin UI & E2E

В `/vault` реализованы реальные формы над защищённым PHP/PostgreSQL Vault: список и создание credentials по девяти профилям, редактирование и отключение, write-only замена секрета, поэтапная ротация с подтверждением внешней проверки, просмотр истории версий без payload и архивирование с запретом при активных привязках. Сессионные права/Workspace-RBAC, CSRF и ETag применяются сервером, при конфликте интерфейс обновляет данные без автоматического повторного выполнения записи. Межмодульная навигация ведёт к привязкам в `/connectors` и `/transfer`. Добавлены настоящие Playwright E2E сценарии против изолированного стенда без HTTP mocks; их запуск не подтверждён в среде сборки, где нет Nuxt зависимостей, PostgreSQL и браузера. [Инструкция и точные ограничения](docs/Credentials-Vault-Admin-UI-E2E-0.3.9.md).

## Версия 0.3.8 — Encrypted Backup & Disaster Recovery

Рабочие operator-only команды `backup:key:generate`, `backup:create`, `backup:verify`, `backup:restore`: потоковый зашифрованный `pg_dump` без открытого SQL-диска, проверка AEAD/SHA-256, локальных файлов и recovery secrets, offline `pg_restore` только в пустую PostgreSQL БД с отдельными новыми каталогами. Полный recovery требует остановки фоновых writers. Native smoke есть; реальное тестирование PostgreSQL — отдельный integration сценарий и не подтверждается без внешней БД. [Инструкция, точные команды и ограничения](docs/Encrypted-Backup-Disaster-Recovery-0.3.8.md). Не реализованы PITR/WAL, S3 object backup, кластерное восстановление и автоматический failover.

## Версия 0.3.7 — Workspace / Inventory / Connector Bindings (Proxmox runtime)

Добавлены не декларации, а исполняемые операции: Proxmox VE HTTPS API с проверкой CA, одноразовый Vault secret grant после пароля+TOTP, `POST /api/v1/connectors/targets/{id}/inspect` и `/sync`, реальные результаты в workspace Inventory с History/Provenance/Reconciliation. Поддерживаются узлы, QEMU VM и LXC containers, стабильный external_id, отказ от частичного импорта через PostgreSQL-транзакцию, защита ETag/CSRF/RBAC и отсутствие plaintext в REST. В `/connectors` можно выбрать asset и одновременно связать credential с Inventory в одной транзакции.

```bash
php tests/proxmox-runtime-smoke.php
php tests/vault-bindings-smoke.php
php scripts/verify-release.php
node admin/tests/static-check.mjs
```

[Инструкция по настоящему подключению Proxmox и Inventory](docs/Proxmox-Workspace-Inventory-0.3.7.md). В версии 0.3.7 внешние коннекторы VMmanager/SSH/WinRM/SNMP ещё не были реализованы для удалённого исполнения; VMmanager добавлен в 0.4.4. PostgreSQL integration, Nuxt build и браузерный E2E требуют проверки на отдельном staging; наличие исходного кода тестов не означает их прохождения.

## Версия 0.3.0 — Inventory / CMDB Stable Integration

Добавлена **работающая межмодульная проверка целостности** Inventory, IPAM, Topology, Catalog, History, Import и Credential Bindings. Проверки выполняются непосредственно в PostgreSQL в read-only транзакции с фиксированным snapshot и ограничением времени. Команды `inventory:integrity` и защищённый `/api/v1/admin/cmdb-integrity` возвращают только агрегированные данные без секретов. Исправлена публикация импортных queue jobs до фиксации транзакции.

```bash
php bin/cajeer version
php bin/cajeer inventory:integrity --json
php tests/cmdb-integrity-smoke.php
php tests/import-dispatch-smoke.php
php scripts/verify-release.php
```

Документация: [GitHub Docs — CMDB 0.3.0](docs/CMDB-0.3.0.md). Добавлена миграция 0016 с provenance и защитой IPAM. Строгий production-допуск требует реального PostgreSQL/Redis integration, Nuxt build, браузерного E2E и подлинных lock-файлов зависимостей. Не подтверждённые проверки нельзя считать пройденными.

## Версия 0.2.9 — Complete Inventory Admin UI & E2E

Рабочая карточка `/inventory/{uuid}` с редактированием по ETag и отображением IPAM, отношений, ревизий и безопасных ссылок на credentials. Сквозная навигация Inventory/History/IPAM/Topology/Transfer с сохранением workspace через URL; восстановление идемпотентности импорта при потерянном ответе и автообновление состояния batch. Два новых настоящих browser E2E-сценария для disposable staging: создание/изменение объекта и межмодульные переходы, а также потеря HTTP-ответа после записи импортного пакета на сервере.

```bash
php scripts/verify-release.php
cd admin
npm run test:contracts
npm run test:static
# Только на staging с отдельной PostgreSQL, активным Nuxt и нужными env:
npm run test:e2e:preflight && npm run test:e2e
```

[GitHub Docs — Complete Inventory Admin UI & E2E](docs/Complete-Inventory-Admin-UI-E2E.md). Новых SQL-миграций и REST endpoints нет. В текущей среде нет `pdo_pgsql` и npm registry; внешний PostgreSQL integration, Nuxt production build и браузерный E2E должны быть подтверждены отдельно. Отсутствующие `composer.lock` и `admin/package-lock.json` по-прежнему блокируют strict release-gate.

## Версия 0.2.8 — Inventory Import / Export & Credential Bindings

Рабочий bounded CSV/JSON import с preview, PostgreSQL batches и queue worker, отчётами по строкам, идемпотентностью и использованием 0.2.7 reconciliation. Workspace-aware экспорт CSV/JSON с защитой от spreadsheet formulas и без секретов. Привязки **существующих** credentials к assets с контролем workspace через FK (без выдачи `encrypted_payload`). Admin UI `/transfer`.

```bash
php bin/cajeer migrate
php bin/cajeer migrate:validate
php tests/transfer-smoke.php
php scripts/verify-release.php
# Только на PostgreSQL 17+/18 в cajeer_test_*:
CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_transfer php tests/transfer-postgres-integration.php
```

Инструкция: [GitHub Docs — Inventory Import/Export & Credentials](docs/Inventory-Transfer-Credentials.md). Реальный PostgreSQL integration, frontend Nuxt build и браузерный E2E необходимо подтвердить в целевом окружении.

## Версия 0.2.7 — Inventory History, Provenance & Reconciliation

Новая реальная PostgreSQL-история изменений объектов, происхождение полей, приём idempotent
наблюдений источника `import`, отклонение устаревших событий, сохранение ручных overrides и
конфликтов, безопасное восстановление прежних значений. Доступ ограничен RBAC, членством в
workspace, серверной сессией и CSRF. Рабочая панель `/history`.

```bash
php bin/cajeer migrate
php bin/cajeer migrate:validate
php tests/history-smoke.php
# Только изолированная PostgreSQL БД cajeer_test_*:
CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_history \
  php tests/history-postgres-integration.php
```

Подробности: [GitHub Docs — Inventory History](docs/Inventory-History-Provenance.md).

## Версия 0.2.3 — Inventory Assets & CRUD Engine

Реальный PostgreSQL Inventory CRUD: типизированные ручные объекты (servers, clusters, VMs,
containers, routers, workstations), фильтрация/пагинация, workspace-aware RBAC,
CSRF, атомарный audit, versioned ETag/If-Match, мягкое удаление и восстановление.
Рабочий Nuxt `/inventory` получает и сохраняет данные исключительно через PHP API.
Изменения источников Proxmox/VMmanager/SSH/WinRM вручную заблокированы.

```bash
php bin/cajeer migrate
php bin/cajeer migrate:validate
php tests/inventory-smoke.php
# Только отдельная PostgreSQL БД cajeer_test_*, не production:
CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_inventory \
    php tests/inventory-crud-postgres-integration.php
```

Подробности: [docs/Inventory.md](docs/Inventory.md). Старые миграции не изменялись.
Реальные PostgreSQL/Redis, Nuxt build и E2E требуют проверки в целевой среде.

## Версия 0.2.2 — Organizations, Workspaces & Ownership

Рабочая PostgreSQL-модель организаций, рабочих пространств и участников (owner/manager/viewer),
изолированные списки существующих CMDB-объектов, назначение владельцев, перенос между
пространствами одной организации с обязательными RBAC/CSRF и атомарным аудитом.
Миграция `0009_organizations_workspaces.sql` сохраняет UUID и содержимое старых Inventory-записей,
а новым администраторам инсталлятор назначает владельца default workspace.
Admin UI: `/workspaces`; REST API: `/api/v1/organizations`, `/api/v1/workspaces`.

```bash
php bin/cajeer migrate
php bin/cajeer migrate:validate
php tests/workspaces-smoke.php
```

Подробности: [docs/Organizations-and-Workspaces.md](docs/Organizations-and-Workspaces.md).

**Полный Inventory CRUD пока не реализован** (целевая 0.2.3). PostgreSQL integration, Nuxt build,
Composer/npm lock-файлы и browser E2E требуют проверки на целевой инфраструктуре.

## Версия 0.2.1 — Core Stabilization & Inventory Readiness

Добавлен **работающий PostgreSQL-предпроверяющий механизм** `InventoryReadiness`: проверяет существующую
таблицу `inventory_assets`, типы колонок, пустые обязательные поля и JSONB-форматы, не
разглашая содержимое инфраструктурных объектов. Миграция `0008_inventory_readiness.sql`
вводит восемь проверяемых ограничений и четыре индекса, не изменяя старые записи.

```bash
php bin/cajeer inventory:preflight --json        # только чтение текущей БД
php bin/cajeer migrate                           # после backup
php bin/cajeer inventory:constraints --apply     # после очистки legacy данных
php bin/cajeer inventory:preflight --strict --json
php tests/inventory-readiness-smoke.php
```

Операции `inventory:constraints --apply` и `migrate` меняют SQL-схему — использовать
с запланированным окном обслуживания и резервной копией. Доступ к Inventory CRUD не
открыт (запланирован на 0.2.3); пользовательские данные не переписываются.
Подробно: [docs/Inventory-Readiness.md](docs/Inventory-Readiness.md).

**Локальная проверка:** регрессионные native smoke; реальный PostgreSQL/Redis,
Nuxt build, браузерный E2E и воспроизводимые lock-файлы остаются непроверенными,
так как в среде отсутствуют PostgreSQL, `pdo_pgsql`, Composer и сетевой npm registry.
`release:check --strict` должен продолжать возвращать отказ, пока условия не выполнены.

## Версия 0.2.0 — Production-oriented Core

Этот релиз включает **рабочую проверку готовности к развёртыванию** и исполняемые
регрессионные сценарии поверх функционала 0.1.1–0.1.9: единая версия релиза,
`release:check`, production gate по PostgreSQL/Redis/queue/scheduler/storage/миграциям,
согласованность marker установки с БД, проверка SSL/TLS и изоляции файлов,
проверки настоящих lockfiles и Nuxt SSR build. Добавлены авто-проверки внешнего HTTP
и отдельные интеграционные тесты для PostgreSQL 17+/Redis.

```bash
php bin/cajeer release:check --json
php scripts/verify-release.php
# После установки всех зависимостей, настройки isolated staging и проверки deployment:
php bin/cajeer release:check --strict --json
CAJEER_SMOKE_URL=https://staging.example.com php scripts/smoke-http.php
```

**Ограничение проверки:** в среде сборки недоступны PostgreSQL, pdo_pgsql и npm registry.
Настоящие `composer.lock`, `admin/package-lock.json`, Nuxt build и browser E2E здесь
не получены. `--strict` **не будет** сообщать об успешном production-допуске до их появления.
Это сознательная защита от фиктивной готовности. Инструкция и все команды —
[docs/Production-Core.md](docs/Production-Core.md).

Архитектура остаётся веб-ресурсом — не ОС и не заменой Proxmox/VMmanager.
До последующих версий коннекторы внешних инфраструктурных систем остаются недоступны.

## Версия 0.1.9 — Admin UI & End-to-End Integration

Nuxt 3 SSR Admin UI с реальными PHP API: вход с TOTP, управление пользователями и ролями, sessions/API tokens, 2FA, журнал аудита, системный dashboard и диагностические задания через queue. Сервер проверяет RBAC, CSRF и cookie-сессию для каждой операции; API-токены не обладают правами Admin UI.

**Патч:** поверх 0.1.8. Перед миграцией сохраните backup PostgreSQL, затем `php bin/cajeer migrate`; новая миграция `0007_admin_ui_permissions.sql` назначает 4 новых разрешения только administrator. Сборка UI: `cd admin && npm install && npm run build`. Для Nginx используйте схему same-origin из `examples/nginx/cajeerservers-tls.conf`. Подробности: [docs/Admin-UI.md](docs/Admin-UI.md).

**Проверки:** `php tests/admin-smoke.php`, `node admin/tests/static-check.mjs`; PostgreSQL интеграция и Playwright E2E требуют отдельного изолированного стенда. В данной среде отсутствие PostgreSQL и npm-зависимостей не позволяет заявить полный E2E-прогон или подтвердить Nuxt production build. Proxmox/VMmanager и Inventory API не объявлены работающими.

## Версия 0.1.8 — Observability & Operational CLI

Реальные liveness/readiness probes, диагностика PostgreSQL/Redis/Queue/Scheduler/Local/S3,
запись HTTP/queue metrics в Prometheus exposition format, OTLP/HTTP JSON spans, защищённый
scrape endpoint и эксплуатационные команды, включая system-report, stats и bounded retention.
Используйте `php bin/cajeer health:live`, `php bin/cajeer health:ready`,
`php bin/cajeer doctor:deep`, `php bin/cajeer metrics:render` и
`php tests/observability-smoke.php`. Полные настройки — [docs/Observability.md](docs/Observability.md).

**Patch:** поверх 0.1.7. Metrics endpoint по умолчанию закрыт и включается только
с отдельным scrape token. Нет открытых инфраструктурных mutation API. Реальные Redis/PostgreSQL/S3
интеграционные тесты в целевой среде обязательны перед production rollout.

## Версия 0.1.7 — Cache, Queue, Scheduler & Storage

Рабочие драйверы Redis cache (RESP2/TLS/ACL), очередей Redis (атомарный Lua) и PostgreSQL (SKIP LOCKED/lease fencing), worker с allowlist типов задач, планировщик PostgreSQL с cron/таймзонами/transactional outbox, локальное атомарное и S3-compatible SigV4 хранилище. Не запускает произвольные PHP/shell-команды из заданий. Доступ только через локальный CLI; инфраструктурные HTTP API не публикуются.

**Патч:** поверх 0.1.6; сделать backup PostgreSQL и выполнить `php bin/cajeer migrate`, затем `php tests/infrastructure-smoke.php`. Описание конфигурации, команд и эксплуатации: [docs/Queue.md](docs/Queue.md), [docs/Scheduler.md](docs/Scheduler.md), [docs/Storage.md](docs/Storage.md).

**Проверено:** native tests, локальный HTTP mock S3 с независимой проверкой SigV4, RESP2 transport fixture, LocalDisk и cron/DST. **Не проверено в текущей среде:** реальный Redis server и PostgreSQL 17/18 — интеграционные тесты предусмотрены, но серверов/`pdo_pgsql` нет. Это не означает полной production-сертификации.

## Версия 0.1.6 — RBAC, Security & Audit

Добавлена **исполняемая реализация** PostgreSQL RBAC (7 разрешений релиза 0.1.6, пользователи/роли/назначение/отзыв), server-side CSRF, общего лимитирования входа, TOTP 2FA с одноразовыми recovery codes, XChaCha20-Poly1305 шифрования секретов, HMAC-подписанных webhooks с persisted inbox и replay protection, транзакционного append-only security audit, а также дополнительных защитных HTTP-заголовков. На новых операциях не возвращаются фиктивные результаты: действие либо записано и проверено в PostgreSQL, либо завершается ошибкой. Деструктивные операции Proxmox/VMmanager по-прежнему не опубликованы.

**Обновление:** 0.1.5 → 0.1.6, резервная копия PostgreSQL, `php bin/cajeer migrate`, `php bin/cajeer migrate:validate`. Прямое применение поверх более старых версий не проверялось. Рабочие маршруты, права и правила MFA: [docs/Security.md](docs/Security.md). Native smoke: `php tests/security-smoke.php`; интеграционный тест на изолированной PostgreSQL: `php tests/security-postgres-integration.php`. В текущей среде PostgreSQL и `pdo_pgsql` недоступны, реальная БД не проверена: эксплуатационную готовность необходимо подтвердить перед публичным развёртыванием.

## Версия 0.1.5 — Authentication & API Tokens

Реализована **аутентификация через PostgreSQL и самоуправление учётными данными**:

- `POST /api/v1/auth/login` — проверка Argon2id, ограничение попыток входа, 12-часовая серверная сессия с `HttpOnly`, `SameSite=Strict`, `Secure` для HTTPS. Авторизация сохраняется в PostgreSQL; session ID и 256-битный случайный секрет проверяются на каждом запросе.
- `GET /api/v1/auth/me`, `/auth/csrf`, `/auth/sessions`, `/auth/tokens` — доступ к собственным сессиям, профилю и метаданным токенов; для bearer required explicit read-scope.
- `POST /api/v1/auth/logout`, `/auth/password`, `/auth/tokens`; `DELETE /api/v1/auth/tokens/{id}`, `/auth/sessions/{id}` — реальные операции с проверкой авторизованной cookie-сессии и `X-CSRF-Token`.
- API bearer tokens имеют формат `at1.<uuid>.<256-bit-secret>`; только SHA-256 полного токена хранится в PostgreSQL, сырой токен возвращается **однократно**, отзыв и expiry применяются при каждом запросе.
- Минимальные scopes: `profile:read`, `sessions:read`, `tokens:read`. Bearer-токены **не могут** создавать/отзывать токены, менять пароль, закрывать сессии или выполнять инфраструктурные действия.
- Смена пароля транзакционно отзывает **все** сессии и API-токены владельца. Для пользователей с включённым 2FA дополнительно требуется действующий TOTP или одноразовый recovery code (с 0.1.6).
- PostgreSQL migration `0004_authentication.sql`: сессии, блокировки входа, `revoked_at` для API-токенов, деактивация пользователей и уникальность email без учёта регистра. Нужна перед первым входом.

**Установка:** применить патч поверх 0.1.4 → `php bin/cajeer migrate` → открыть API login. Для существующей установки повторно запускать `install` нельзя. Подробный пример запросов и требования к Nginx: [docs/Authentication.md](docs/Authentication.md).

**Релиз 0.1.5 не добавляет RBAC/2FA/инфраструктурные API.** Реальные PostgreSQL integration-тесты запускаются **отдельно** и не считаются подтверждёнными при отсутствии `pdo_pgsql` и PostgreSQL 17/18. Native smoke: `php tests/auth-smoke.php`; integration: `php tests/auth-postgres-integration.php` с явными переменными тестовой БД.

## Версия 0.1.4 — Installer & Initial Setup

В 0.1.4 реализован **настоящий одноразовый установщик**, а не CLI-заглушка:

- `php bin/cajeer install` и `installer/cli/install.php` — интерактивная/неинтерактивная настройка без пароля в аргументах командной строки; секреты можно прочитать из файлов.
- `php bin/cajeer install:check`, `install:status`, `install:web-token`, `install:recover` — preflight, status, одноразовая активация web installer и восстановление marker после сбоя.
- `GET/POST /install` — HTTP-установка через `public/index.php`, session CSRF, одноразовый код из серверного CLI, HTTPS (или loopback в local), запрет повторной установки.
- Проверка PostgreSQL 17+, реальный migration runner 0.1.3, создание первого администратора с Argon2id-хешем и ролью `administrator` в одной транзакции с DB installation marker и записью аудита.
- `.env` записывается атомарно с правами 0600 и случайным APP_KEY; `storage/app/installed.json` записывается только после DB commit; специальная команда восстановления marker.
- Native smoke-тесты установщика и отдельный интеграционный тест на **пустой одноразовой PostgreSQL**.

Полная инструкция: [docs/Installation.md](docs/Installation.md). Установка не открывает доступ к серверным действиям: login, RBAC enforcement и управление инфраструктурой появятся в следующих релизах.

**Для установки требуются PostgreSQL 17+, PHP ext-pdo_pgsql и права на миграции.** Никаких результатов с реальной БД нельзя считать подтверждёнными без запуска `tests/installer-postgres-integration.php` в соответствующем окружении.

## Версия 0.1.3 — Database & Migration Engine

0.1.3 добавляет **настоящую PostgreSQL persistence-инфраструктуру**, не публикуя незащищённые API и не притворяясь, что auth/inventory уже реализованы:

- `ConnectionFactory` — PDO PostgreSQL и MySQL/MariaDB из структурированной конфигурации, защита DSN, connect timeouts, TLS-параметры PostgreSQL, non-persistent connections, отключённые emulate prepares;
- `DatabaseManager` — ленивое подключение, проверка соединения, транзакции, вложенные savepoints, ограниченные повторы только для serialization/deadlock;
- `MigrationRunner` — реальное выполнение SQL PostgreSQL, advisory-lock против параллельного запуска, атомарность каждой миграции, `cajeer_schema_migrations` с SHA-256 checksum, недопущение повторного SQL, обнаружение изменённых/удалённых/непорядковых миграций, `--dry-run` без изменений БД;
- `SqlStatementParser` — разбор миграций с SQL-строками, вложенными комментариями, dollar-quoted PL/pgSQL блоками;
- `0002_rbac_relations.sql` — настоящие таблицы user_roles, role_permissions, индексы токенов и аудита;
- CLI `database:check`, `migrate`, `migrate:status`, `migrate:pending`, `migrate:validate` (также `schema:check`) и рабочие `bin/migrate.php`, `bin/schema-check.php`.

**Поддержка миграций в 0.1.3: PostgreSQL 17+**. MySQL/MariaDB PDO-подключение поддерживается, но SQL-миграции для этих СУБД пока неполные и **намеренно заблокированы**. Ни одна миграция не запускается по HTTP. Аутентификация, permissions, очередь и интеграции Proxmox/VMmanager остаются в следующих релизах.

### Конфигурация PostgreSQL

```bash
cp .env.example .env
# Указать в .env:
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=cajeerservers
# DB_USERNAME=cajeer
# DB_PASSWORD=<private-value>
# Для удалённой production-БД:
# DB_SSLMODE=verify-full
# DB_SSLROOTCERT=/etc/ssl/certs/your-database-ca.pem
```

Для PostgreSQL требуется **PHP ext-pdo_pgsql**; установить пакет PHP-расширения вместе с PHP 8.4+. У пользователя БД должны быть полномочия на создание схемных объектов и, при первом запуске, `pgcrypto` (`CREATE EXTENSION IF NOT EXISTS pgcrypto` в начальной миграции). **Перед первым `migrate` сделайте резервную копию БД.** Если таблицы уже создавались вручную без журнала миграций, мигратор завершится отказом — понадобится контролируемая сверка и baseline. `migrate` не пытается автоматически «принять» неотслеживаемую схему.

```bash
php bin/cajeer database:check
php bin/cajeer migrate:status
php bin/cajeer migrate --dry-run
php bin/cajeer migrate
php bin/cajeer migrate:validate
php bin/cajeer migrate:pending --json
# альтернативные entrypoints:
php bin/migrate.php --dry-run
php bin/schema-check.php
```

При ошибке миграции транзакция **текущего SQL-файла** откатывается, уже успешно применённые предыдущие миграции сохраняются. Не редактируйте применённые `.sql` — добавляйте новый файл с большей версией. Если checksum не совпал либо журнал содержит удалённую миграцию, выполнение блокируется. PostgreSQL DDL, не допускающий транзакций (например, `CREATE INDEX CONCURRENTLY`), не поддерживается этим transactional migration runner; пишите транзакционно совместимые изменения.

### Проверки

```bash
APP_ENV=local php tests/runtime-smoke.php
APP_ENV=local php tests/http-smoke.php
APP_ENV=local php tests/database-smoke.php
# Тест с НАСТОЯЩИМ PostgreSQL запускается только на отдельной disposable БД:
# CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_integration \
# CAJEER_PG_TEST_HOST=127.0.0.1 CAJEER_PG_TEST_USERNAME=cajeer \
# CAJEER_PG_TEST_PASSWORD='...' php tests/database-postgres-integration.php
```

`database-smoke.php` тестирует транзакции, блокировки, checksum и обработку ошибок через PDO test double; он **не заменяет** выполнение интеграционного теста на PostgreSQL 17/18. Интеграционный тест меняет переданную тестовую БД и требует её изоляции. Не указывайте production DB. Composer lockfile всё ещё должен быть сгенерирован и проверен в среде с Composer 2.

## Версия 0.1.2 — HTTP Kernel & REST API

Функциональность 0.1.1 (bootstrap, `.env`, DI, жизненный цикл приложения, diagnostics, CLI, JSONL-логирование) сохранена. Добавлен **работающий HTTP pipeline**:

- метод-ориентированный router с группами префиксов, параметрами пути `{name}`, автоматическим HEAD и OPTIONS, обработкой 404/405;
- глобальные middleware: `Accept`, ограничение тела **1 МиБ**, безопасные HTTP-заголовки, access logging (без query string), request ID;
- строгий JSON object parser и валидация обязательных полей, типов, длины, enum и UUID для маршрутов с JSON schema; ошибки **400/406/413/415/422**;
- нормализованные ошибки `application/problem+json` (status, code, request_id), перехват 500 без публикации исключений или секретов;
- использование **Symfony HttpFoundation** для Request/Response при установленном Composer; независимый от vendor HTTP fallback для диагностики и native тестов;
- рабочие публичные API-операции `GET /api/v1/health` (проверка **только** prerequisites runtime, 200 или 503) и `GET /api/v1/system` (публичная информация: название, версия, API v1), плюс `GET /`;
- спецификация OpenAPI **3.1.1** описывает только реализованные операции, CI и тесты расширены.

**В версии 0.1.2 ещё не было реализовано:** аутентификация, RBAC, управление инфраструктурой, исполнение скриптов, webhooks ingestion, синхронизация, реальное Inventory, PostgreSQL migrations, Redis jobs, VMmanager/Proxmox API. Их маршруты **не зарегистрированы и возвращают 404**. В частности, нельзя делать POST для запуска синхронизации и получать фиктивное `accepted: true`.

`config/security.php` пока содержит **настройки будущих механизмов**, а не действующие RBAC, 2FA, CSRF или token auth. До реализации этих механизмов нельзя публиковать привилегированные API-маршруты.

## Требования

- PHP 8.4+ (целевой 8.5), `ext-json`, `ext-pdo`, **`ext-pdo_pgsql` для PostgreSQL**, `ext-openssl`, `ext-sodium`.
- Nginx/PHP-FPM (Apache опционально), `public/` — единственный DocumentRoot.
- Composer 2 для Symfony Components. HTTP, CLI и native tests также работают без Composer посредством самостоятельного HTTP fallback.
- `storage/logs`, `storage/cache`, `storage/tmp` доступны на запись процессу PHP.

## Локальная установка

```bash
cp .env.example .env
# APP_ENV=local, APP_DEBUG=false; никогда не коммитьте .env
composer install --no-interaction
php bin/cajeer doctor
php tests/runtime-smoke.php
php tests/http-smoke.php
php -S 127.0.0.1:8080 -t public
```

Проверки публичного API:

```bash
curl -i http://127.0.0.1:8080/api/v1/health
curl -i http://127.0.0.1:8080/api/v1/system
curl -i -X OPTIONS http://127.0.0.1:8080/api/v1/system
curl -i -X POST http://127.0.0.1:8080/api/v1/system  # HTTP 405
curl -i http://127.0.0.1:8080/api/v1/actions         # HTTP 404, no fake action
```

## Production configuration

1. Используйте `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://example.org`.
2. Сгенерируйте секретный ключ: `php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'` и задайте `APP_KEY` через секретное окружение или защищённый `.env`.
3. `.env`, `core/`, `config/` и `storage/` **вне document root**. Запретите публичную выдачу служебных файлов. Сконфигурируйте TLS и proxy headers на Nginx.
4. `php bin/cajeer doctor --json` должен вернуть `ok:true`. Не считайте проверку runtime проверкой состояния БД или внешних сервисов.
5. Установите и зафиксируйте зависимости через `composer.lock` в доверенной сетевой среде. В архив не включён искусственный непроверенный lockfile.
6. Настройте доступ на запись в `storage/logs` и ротацию журналов. Запросы логируются без query string и без тела.

**Важно:** 0.1.3 реализует реальный слой PostgreSQL и миграции, но ещё **не является полностью production-ready приложением**. Реальная защита операций и хранение данных планируются в следующих релизах.

## Тестирование

```bash
APP_ENV=local APP_DEBUG=false php tests/runtime-smoke.php
APP_ENV=local APP_DEBUG=false php tests/http-smoke.php
APP_ENV=local APP_DEBUG=false php bin/cajeer self:test
# после composer install
APP_ENV=local APP_DEBUG=false vendor/bin/phpunit
```

Native smoke-tests выполняются без Composer. GitHub CI проверяет PHP 8.4 и 8.5, PHPUnit запускается после установки пакетов. `composer.lock` пока не сгенерирован, поскольку Composer и доступ к registry в среде подготовки отсутствовали.

## Структура

- `core/Runtime/` — Request/Response, error handler и диагностика.
- `core/Http/` — HTTP Kernel, Router, middleware, JSON validation, exceptions.
- `routes/api.php` — реальные маршруты (только root, health, system).
- `core/Api/Controller/` — рабочие controllers для health/system; оставшиеся контроллеры не зарегистрированы.
- `api/openapi.yaml` — API 3.1.1 только для реализованных маршрутов.
- `public/index.php` — front controller.
- `tests/http-smoke.php` — native HTTP tests.

Следующая версия **0.1.5 — Authentication & API Tokens**.


### Network Inventory / IPAM (0.2.4)

Новый раздел `/ipam`: сети IPv4/IPv6, интерфейсы и резервация адресов через PostgreSQL и REST API. Инструкция: [`docs/Network-Inventory-IPAM.md`](docs/Network-Inventory-IPAM.md). Приложение является веб-ресурсом и не изменяет сетевые настройки устройств напрямую.

### Infrastructure Relationships & Topology (0.2.5)

Новый раздел `/topology` показывает хранимые в PostgreSQL связи инфраструктурных объектов и read-only связи IPAM. CRUD отношений защищён RBAC, workspace, CSRF и ETag; PostgreSQL блокирует циклы, неподходящие пары и перенос/soft-delete связанных объектов. Полное описание: [Infrastructure Relationships & Topology](docs/Infrastructure-Relationships-Topology.md). Действия на реальном оборудовании не выполняются.

### Tags, Groups, Search & Filtering (0.2.6)

- Реляционный каталог тегов и групп с workspace-изоляцией, ETag, RBAC, CSRF и аудитом.
- Автоматическая нормализация старых `inventory_assets.tags` и синхронизация новых изменений триггером PostgreSQL.
- Фильтры по тегу, группе, окружению, владельцу, типу, статусу, ОС и источнику; полнотекстовый поиск по имени/external ID и IP lookup.
- `GET /api/v1/inventory/tags`, `/groups`, `/assets` и UI `/catalog`, `/inventory`.
- Миграция `migrations/pgsql/0013_inventory_catalog_search.sql`, `docs/Inventory-Catalog-Search.md`.
- Полный production-gate требует PostgreSQL integration, Nuxt build и browser E2E.

### Vault 0.3.1: криптографический runtime

Секреты Vault шифруются независимым ключом. Пример выпуска: `php bin/cajeer vault:key:generate --output=/etc/cajeerservers/vault.key`; настройте приватный `VAULT_MASTER_KEY_FILE`, примените `php bin/cajeer migrate`, затем `php bin/cajeer vault:init` однократно и `php bin/cajeer vault:check`. `vault:probe` выполняет реальный шифрованный roundtrip в PostgreSQL с гарантированным ROLLBACK. Полные инструкции — `docs/Vault-Cryptography-0.3.1.md`. Обычный HTTP API **не раскрывает** секреты.


### Vault 0.3.2 — зашифрованное хранение credentials

После миграции `0018_encrypted_credentials_crud.sql` и `vault:init` доступны настоящие REST-операции:

- `GET /api/v1/vault/credentials?workspace_id=<uuid>` — список только metadata;
- `POST /api/v1/vault/credentials` — `workspace_id`, `name`, `type`, `secret`, необязательное `description`;
- `GET /api/v1/vault/credentials/{id}` — metadata и ETag;
- `PATCH /api/v1/vault/credentials/{id}` — безопасные metadata / `status` по `If-Match`;
- `PUT /api/v1/vault/credentials/{id}/secret` — замена секретного содержимого по `If-Match`;
- `DELETE /api/v1/vault/credentials/{id}` — архивирование с проверкой Inventory bindings.

В production эти вызовы требуют HTTPS, действующей серверной сессии, соответствующих RBAC permissions,
owner/manager для изменений и CSRF. **Plaintext не возвращается ни одним из перечисленных API.**
Начиная с 0.3.3 поддерживаются структурированные типы Proxmox, VMmanager, SSH, WinRM и SNMP. Подробности: `docs/Vault-Credential-Profiles-0.3.3.md`.
Подробнее: `docs/Vault-Encrypted-CRUD-0.3.2.md`.

### Vault 0.3.3 — проверяемые credential profiles

`CredentialProfile` валидирует **реальное содержимое** профилей: `generic_secret`, `api_token`, `proxmox_api`, `vmmanager_api`, `ssh_password`, `ssh_private_key`, `winrm`, `snmp_v2c`, `snmp_v3`. Весь профиль шифруется через существующий Vault CJV1; неизвестные и некорректные поля отклоняются, секреты не возвращаются в REST. Доступен защищённый `GET /api/v1/vault/profiles` для получения описаний допустимых полей. Замена секрета сохраняет неизменяемый тип credential и требует ETag/CSRF/прав. Полные инструкции и ограничения: `docs/Vault-Credential-Profiles-0.3.3.md`.

### Vault 0.3.4 — Secure Access Control & Secret Consumption

Право `vault.credentials.read` открывает только metadata; `vault.credentials.use` отдельно проверяется сервером. `POST /api/v1/vault/credentials/{id}/authorize-use` после CSRF, пароля и свежего TOTP выпускает одноразовое внутреннее разрешение (TTL 120 секунд). Оно связано с текущей сессией, Inventory asset, credential, purpose и версией. **REST никогда не расшифровывает и не возвращает plaintext**; только доверенный серверный адаптер может вызвать `SecretAccessService::consumeForAsset()` с callback, который получает материал на время операции. Подробнее: `docs/Vault-Secret-Access-0.3.4.md`.

### Vault 0.3.5 — Credential Versioning & Rotation

Стадии замены секрета: `POST /api/v1/vault/credentials/{id}/rotation` → оператор проверяет новую учётную запись **вне CajeerServers** → `POST .../rotation/{revision}/activate` с `{"confirmed":true}`. Неиспользованную версию можно отменить. История возвращает только состояние и даты, без ciphertext.

Офлайн-ротация ключа: `php bin/cajeer vault:key:rotate --next-key-file=/private/new.key --confirm-offline`; затем переключить `VAULT_MASTER_KEY_FILE` на новый файл и перезапустить workers. **Не запускать при работающих PHP/queue workers.** Подробности в `docs/Vault-Versioning-Rotation-0.3.5.md`.

### Vault 0.3.6 — Workspace / Inventory / Connector Bindings

`core/Connector/ConnectorBindingService.php` выполняет PostgreSQL CRUD конфигураций подключений (workspace, provider, DNS/IP, порт, состояние, optional Inventory asset), `bind/unbind` и безопасное получение metadata-ссылок на credentials. В отличие от будущих Connector SDK эти операции **не делают сетевые подключения**. `CredentialBindingService` проверяет допустимость purpose для типа Vault credential; SQL-триггеры в `0021_vault_connector_bindings.sql` запрещают cross-workspace и несовместимые/неактивные привязки. Отзыв или ротация credential не раскрывает секрет и не пересоздаёт binding; архивирование требует предварительно удалить все привязки. API защищены session/RBAC/CSRF и ETag; Nuxt `/connectors` работает с реальным API. Полные инструкции: `docs/Vault-Workspace-Inventory-Connector-Bindings-0.3.6.md`.
