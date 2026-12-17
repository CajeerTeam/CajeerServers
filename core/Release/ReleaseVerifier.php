<?php
declare(strict_types=1);

namespace Cajeer\Servers\Release;

use JsonException;
use RuntimeException;

/** Verify the actual source tree, metadata and dependency artifacts before a release is deployed. */
final class ReleaseVerifier
{
    public function __construct(private readonly string $root) {}

    /** @return array{ok:bool,version:string,checks:list<array{name:string,ok:bool,detail:string}>} */
    public function verify(bool $deployment = false): array
    {
        $checks = [];
        $check = static function (string $name, bool $ok, string $detail) use (&$checks): void {
            $checks[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
        };
        $version = trim($this->read('VERSION') ?? '');
        $check('semver', preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D', $version) === 1,
            'VERSION must be SemVer.');
        $release = $this->json('release.json');
        $admin = $this->json('admin/package.json');
        $composer = $this->json('composer.json');
        $check('release_version', ($release['version'] ?? null) === $version, 'release.json must match VERSION.');
        $sdk = $this->json('packages/ts-sdk/package.json');
        $check('sdk_version', ($sdk['version'] ?? null) === $version, 'TypeScript SDK version must match VERSION.');
        $check('admin_version', ($admin['version'] ?? null) === $version, 'Nuxt package version must match VERSION.');
        $check('composer_project', ($composer['name'] ?? null) === 'cajeer/cajeerservers', 'Composer project metadata must be consistent.');

        $api = $this->read('api/openapi.yaml');
        $secondary = $this->read('openapi.yaml');
        $check('openapi_copies', $api !== null && hash_equals(hash('sha256', $api), hash('sha256', (string) $secondary)),
            'Both OpenAPI documents must be identical.');
        $apiVersion = null;
        if ($api !== null && preg_match('/^info:\s*\R(?:(?:^[ \t]+.*\R)|(?:^\s*\R))*?^[ \t]+version:\s*[\'\"]?([^\s\'\"]+)/m', $api, $match) === 1) {
            $apiVersion = $match[1];
        }
        $check('openapi_version', $apiVersion === $version && str_contains((string)$api, 'openapi: 3.1.1'),
            'OpenAPI must match VERSION and use 3.1.1.');
        foreach (['public/index.php', 'core/bootstrap.php', 'bin/cajeer', 'routes/api.php',
                  'core/Auth/SessionService.php', 'core/Auth/VerifiedExternalIdentity.php', 'migrations/pgsql/0065_authentication_core.sql', 'tests/auth-postgres-integration.php', 'docs/Authentication-Core-Refactoring-1.0.2.md',
                  'core/Auth/Oidc/SkiF4erConfig.php', 'core/Auth/Oidc/OidcHttp.php', 'core/Auth/Oidc/OidcTokenVerifier.php',
                  'core/Auth/Oidc/SkiF4erProvider.php', 'core/Auth/Oidc/SkiF4erFlow.php',
                  'migrations/pgsql/0066_skif4er_oidc.sql', 'tests/skif4er-oidc-smoke.php', 'tests/skif4er-oidc-https-integration.py', 'docs/SkiF4er-ID-Provider-1.0.3.md',
                  'core/Auth/Oidc/SkiF4erLoginService.php', 'core/Auth/Oidc/SkiF4erLoginController.php', 'core/Cli/SkiF4erIdentityCommands.php', 'migrations/pgsql/0067_skif4er_browser_login.sql',
                  'tests/skif4er-login-smoke.php', 'tests/skif4er-login-postgres-integration.php', 'docs/SkiF4er-ID-Login-1.0.4.md',
                  'core/Auth/Oidc/SkiF4erAccounts.php', 'core/Auth/Oidc/SkiF4erAccountController.php',
                  'migrations/pgsql/0068_skif4er_accounts.sql','tests/skif4er-accounts-smoke.php','tests/skif4er-accounts-postgres-integration.php','docs/SkiF4er-Account-Linking-Registration-1.0.5.md',
                  'core/Auth/SsoTransactionLock.php','core/Auth/Oidc/SkiF4erSessionController.php','core/Auth/Oidc/SkiF4erSessionRevocation.php','migrations/pgsql/0069_sso_sessions_logout.sql',
                  'tests/skif4er-sso-smoke.php','tests/skif4er-sso-postgres-integration.php','docs/SkiF4er-MFA-Sessions-SSO-1.0.6.md',
                  'core/Auth/Oidc/IdentityPolicy.php','core/Auth/Oidc/IdentityAdministration.php','core/Auth/Oidc/IdentityAdministrationController.php',
                  'migrations/pgsql/0070_identity_administration.sql','admin/pages/identity.vue',
                  'core/AI/OpenAIConfig.php','core/AI/ResponsesTransport.php','core/AI/ResponsesClient.php',
                  'core/AI/OpenAIGateway.php','core/AI/PostgresUsageStore.php','core/Cli/OpenAICommands.php',
                  'migrations/pgsql/0071_openai_api_usage.sql','tests/openai-api-smoke.php',
                  'tests/openai-https-integration.py','tests/openai-tls-negative.php','tests/openai-postgres-integration.php',
                  'docs/OpenAI-API-Integration-1.1.1.md',
                  'tests/skif4er-identity-admin-smoke.php','tests/skif4er-identity-admin-postgres-integration.php','docs/SkiF4er-Identity-Administration-1.0.7.md',
                  'core/Auth/Oidc/OidcNetworkPolicy.php','core/Cli/LocalAccessRecoveryCommands.php',
                  'tests/skif4er-security-recovery-smoke.php','docs/SkiF4er-Security-Recovery-1.0.8.md',
                  'tests/skif4er-oidc-full-postgres.py','tests/skif4er-oidc-full-postgres.php',
                  'scripts/verify-skif4er-live.php','tests/skif4er-acceptance-smoke.py',
                  'admin/tests/e2e/skif4er-login.spec.ts','docs/SkiF4er-Full-Auth-Acceptance-1.0.9.md',
                  'tests/skif4er-stable-release-smoke.py','docs/SkiF4er-Stable-Release-1.1.0.md',
                  'migrations/pgsql/0007_admin_ui_permissions.sql', 'migrations/pgsql/0008_inventory_readiness.sql',
                  'core/Inventory/InventoryReadiness.php', 'migrations/pgsql/0009_organizations_workspaces.sql',
                  'core/Workspace/WorkspaceService.php', 'core/Workspace/WorkspaceController.php',
                  'core/Inventory/CatalogService.php', 'core/Inventory/CatalogController.php',
                  'migrations/pgsql/0013_inventory_catalog_search.sql', 'admin/pages/catalog.vue', 'admin/nuxt.config.ts',
                  'migrations/pgsql/0015_inventory_transfer_credentials.sql', 'core/Inventory/TransferFormat.php',
                  'core/Inventory/TransferService.php', 'core/Inventory/CredentialBindingService.php',
                  'core/Inventory/TransferController.php', 'admin/pages/transfer.vue',
                  'core/Inventory/CmdbIntegrity.php', 'docs/CMDB-0.3.0.md',
                  'migrations/pgsql/0016_cmdb_stability.sql',
                  'migrations/pgsql/0017_vault_key_verifier.sql', 'core/Credentials/VaultMasterKey.php',
                  'core/Credentials/VaultCrypto.php', 'core/Credentials/CredentialsVault.php',
                  'core/Cli/VaultCommands.php', 'tests/vault-crypto-smoke.php',
                  'migrations/pgsql/0018_encrypted_credentials_crud.sql', 'core/Credentials/CredentialInput.php',
                  'core/Credentials/CredentialStore.php', 'core/Credentials/CredentialController.php',
                  'tests/vault-crud-smoke.php', 'core/Credentials/CredentialProfile.php',
                  'tests/vault-profiles-smoke.php',
                  'migrations/pgsql/0020_vault_versioning_rotation.sql',
                  'core/Credentials/VaultKeyRotation.php', 'core/Credentials/CredentialVersionService.php',
                  'core/Credentials/CredentialVersionController.php',
                  'tests/vault-rotation-smoke.php',
                  'migrations/pgsql/0022_vault_validated_rotation.sql', 'tests/vault-stable-smoke.php',
                  'core/Backup/BackupService.php', 'core/Backup/PostgresStream.php', 'core/Backup/EncryptedArchive.php', 'core/Backup/ArchiveWriter.php',
                  'core/Backup/BackupKey.php', 'core/Cli/BackupCommands.php', 'tests/backup-smoke.php',
                  'tests/backup-postgres-integration.php', 'admin/pages/vault.vue',
                  'admin/composables/vaultProfiles.ts', 'admin/tests/e2e/vault-ui.spec.ts',
                  'admin/tests/vault-ui-contract.mjs', 'core/Integration/ConnectorRegistry.php',
                  'core/Connector/ConnectorRuntimeService.php','core/Connector/SnmpTransport.php','core/Connector/SnmpSession.php','core/Connector/RouterConnector.php','core/Connector/ConnectorHealthMonitor.php','core/Connector/ConnectorConcurrency.php','tests/snmp-health-smoke.php','tests/snmp-protocol-integration.sh','tests/snmp-protocol-integration.php','tests/connector-health-postgres-integration.php','docs/SNMP-Connector-Health-0.4.6.md','migrations/pgsql/0026_connector_health.sql', 'core/Connector/HttpsTransport.php',
                  'core/Connector/EndpointPolicy.php', 'tests/connector-runtime-smoke.php',
                  'core/Connector/ConnectorExecutionService.php', 'core/Connector/ConnectorActionService.php', 'core/Connector/ConnectorActionDriver.php', 'core/Integration/ConnectorExtensionLoader.php', 'migrations/pgsql/0028_connector_actions.sql', 'tests/connector-actions-smoke.php', 'tests/connector-actions-postgres-integration.php', 'tests/connector-actions-https-integration.py', 'tests/connector-sdk-integration.sh', 'docs/Connector-Actions-SDK-0.4.8.md', 'core/Connector/ConnectorEventService.php', 'core/Connector/ConnectorEventController.php', 'core/Connector/ConnectorEventPayload.php', 'migrations/pgsql/0027_connector_events.sql', 'tests/connector-events-smoke.php', 'tests/connector-events-postgres-integration.php', 'docs/Connector-Events-0.4.7.md', 'core/Cli/ConnectorCommands.php',
                  'migrations/pgsql/0023_connector_execution.sql', 'tests/connector-execution-smoke.php',
                  'migrations/pgsql/0024_connector_reconciliation.sql', 'tests/connector-reconciliation-smoke.php', 'core/Connector/VmmanagerConnector.php',
                  'core/Connector/ConnectorTransportException.php', 'tests/vmmanager-runtime-smoke.php',
                  'tests/vmmanager-https-integration.py', 'tests/vmmanager-postgres-integration.php', 'admin/components/ConnectorLifecycle.vue', 'admin/composables/connectorLifecycle.ts', 'admin/tests/connector-lifecycle-contract.mjs', 'admin/tests/e2e/connector-lifecycle.spec.ts', 'tests/connector-e2e-fixture.py', 'docs/Connector-Admin-UI-E2E-0.4.9.md', 'docs/Connector-Framework-Stable-0.5.0.md', 'core/Connector/ConnectorReadiness.php', 'tests/connector-stability-smoke.php', 'tests/connector-stability-https-integration.py','core/Collector/CollectionRuntimeService.php','core/Collector/CollectorRegistry.php','migrations/pgsql/0029_collection_runtime.sql','tests/collector-runtime-smoke.php','docs/Collector-Runtime-0.5.1.md','core/Script/ScriptRegistry.php','core/Script/ScriptVersion.php','core/Script/ScriptTemplate.php','migrations/pgsql/0030_script_registry.sql','tests/script-registry-smoke.php','tests/script-registry-postgres-integration.php','docs/Script-Registry-0.5.2.md','bin/script-sign.php','admin/pages/scripts.vue','core/Script/ScriptRunner.php','core/Script/ScriptExecution.php','core/Script/ScriptExecutionPolicy.php','migrations/pgsql/0031_script_execution.sql','tests/script-execution-smoke.php','tests/script-execution-postgres-integration.php','tests/script-sandbox-integration.php','docs/Secure-Script-Execution-0.5.3.md','deploy/systemd/cajeer-script-worker.service','deploy/systemd/cajeer-script-worker.timer','core/Script/ScriptOutputParser.php','core/Script/DataNormalizer.php','tests/script-output-smoke.php','docs/Output-Parsers-0.5.4.md','core/Collector/CollectionSchedule.php','migrations/pgsql/0032_collection_plans.sql','tests/collection-plans-smoke.php','tests/collection-plans-postgres-integration.php','docs/Collection-Jobs-0.5.5.md','core/Metrics/MetricStore.php','core/Metrics/MetricBatch.php','core/Connector/PrometheusConnector.php','migrations/pgsql/0033_metric_storage.sql','tests/metrics-smoke.php','tests/metrics-https-integration.py','tests/metrics-postgres-integration.php','admin/components/ConnectorMetrics.vue','docs/Metrics-Scraping-0.5.6.md','core/Ingestion/IngestionService.php','core/Ingestion/IngestionController.php','core/Collector/WebhookCollector.php','migrations/pgsql/0034_data_ingestion.sql','tests/ingestion-smoke.php','tests/ingestion-postgres-integration.php','tests/ingestion-https-integration.py','examples/ingestion/send.py','admin/components/ConnectorIngestion.vue','deploy/systemd/cajeer-ingestion-worker.service','deploy/systemd/cajeer-ingestion-worker.timer','deploy/systemd/cajeer-ingestion-retention.service','deploy/systemd/cajeer-ingestion-retention.timer','docs/Data-Ingestion-0.5.7.md','docs/Data-Exchange-0.5.8.md','core/ImportExport/ExportManager.php','core/ImportExport/ImportManager.php','core/ImportExport/ExporterRegistry.php','core/ImportExport/DataExchangeController.php','core/ImportExport/WebhookDelivery.php','migrations/pgsql/0035_data_exchange.sql','tests/data-exchange-smoke.php','tests/data-export-https-integration.py','admin/components/ConnectorDataExport.vue','packages/php-sdk/src/Exporter.php','deploy/systemd/cajeer-data-export-worker.service','deploy/systemd/cajeer-data-export-worker.timer','admin/pages/collections.vue','admin/composables/collectionNavigation.ts','admin/tests/collection-navigation-contract.mjs','admin/tests/e2e/data-collection.spec.ts','docs/Data-Collection-Admin-0.5.9.md','core/Collector/CollectionReadiness.php','migrations/pgsql/0036_collection_stability.sql','tests/collection-stability-smoke.php','scripts/build-release.sh','scripts/verify-browser-e2e.sh','admin/tests/e2e/verify-report.mjs','admin/tests/e2e/report-contract.mjs','deploy/systemd/cajeer-script-retention.service','deploy/systemd/cajeer-script-retention.timer','docs/Data-Collection-Stable-0.6.0.md','core/Connector/ProxmoxApiClient.php','core/Connector/ProxmoxProfile.php','migrations/pgsql/0037_proxmox_profiles.sql','tests/proxmox-profile-smoke.php','tests/proxmox-profile-https-integration.py','tests/proxmox-profile-postgres-integration.php','docs/Proxmox-Connection-Profiles-0.6.1.md','core/Connector/ProxmoxClusterDiscovery.php','core/Connector/ProxmoxClusterStore.php','migrations/pgsql/0038_proxmox_cluster_discovery.sql','tests/proxmox-cluster-smoke.php','admin/components/ProxmoxClusterDiscovery.vue','docs/Proxmox-Cluster-Discovery-0.6.2.md','core/Connector/ProxmoxGuestDiscovery.php','core/Connector/ProxmoxGuestStore.php','migrations/pgsql/0039_proxmox_guest_discovery.sql','tests/proxmox-guests-smoke.php','admin/components/ProxmoxGuestDiscovery.vue','docs/Proxmox-Guest-Inventory-0.6.3.md','core/Connector/ProxmoxStorageNetworkDiscovery.php','core/Connector/ProxmoxStorageNetworkStore.php','migrations/pgsql/0040_proxmox_storage_network_discovery.sql','tests/proxmox-storage-network-smoke.php','admin/components/ProxmoxStorageNetworkDiscovery.vue','docs/Proxmox-Storage-Network-0.6.4.md','core/Connector/ProxmoxTaskDiscovery.php','core/Connector/ProxmoxTaskStore.php','migrations/pgsql/0041_proxmox_task_history.sql','tests/proxmox-tasks-smoke.php','admin/components/ProxmoxTaskHistory.vue','docs/Proxmox-Task-History-0.6.5.md','core/Connector/ProxmoxPowerPolicy.php','core/Connector/ConnectorActionNotSentException.php','migrations/pgsql/0042_proxmox_safe_actions.sql','docs/Proxmox-Safe-Actions-0.6.6.md','core/Connector/ProxmoxSnapshotPolicy.php','migrations/pgsql/0043_proxmox_snapshots.sql','docs/Proxmox-Snapshots-Console-0.6.7.md','tests/proxmox-snapshots-smoke.php','tests/proxmox-snapshots-https-integration.py','core/Connector/PbsConnector.php','core/Connector/PbsDiscovery.php','core/Connector/PbsStore.php','migrations/pgsql/0044_pbs_backup_integration.sql','tests/pbs-backup-smoke.php','tests/pbs-backup-https-integration.py','tests/pbs-backup-postgres-integration.php','admin/components/PbsBackupDiscovery.vue','docs/Proxmox-Backup-Server-0.6.8.md','admin/pages/proxmox.vue','admin/composables/proxmoxNavigation.ts','admin/tests/proxmox-navigation-contract.mjs','admin/tests/e2e/proxmox-admin.spec.ts','tests/proxmox-admin-fixture-integration.py','docs/Proxmox-Admin-UI-E2E-0.6.9.md','core/Connector/ProxmoxLiveVerifier.php','scripts/verify-proxmox-live.php','migrations/pgsql/0045_proxmox_task_recovery.sql','docs/Proxmox-Integration-Stable-0.7.0.md','core/Connector/VmmanagerProfile.php','migrations/pgsql/0046_vmmanager_profiles.sql','docs/VMmanager-Connection-Profile-0.7.1.md','core/Connector/VmmanagerApiClient.php','docs/VMmanager-API-Authentication-0.7.2.md','core/Connector/VmmanagerClusterDiscovery.php','core/Connector/VmmanagerClusterStore.php','migrations/pgsql/0047_vmmanager_cluster_discovery.sql','admin/components/VmmanagerClusterDiscovery.vue','docs/VMmanager-Cluster-Discovery-0.7.3.md','core/Connector/VmmanagerGuestDiscovery.php','core/Connector/VmmanagerGuestStore.php','migrations/pgsql/0048_vmmanager_guest_discovery.sql','admin/components/VmmanagerGuestDiscovery.vue','docs/VMmanager-Guest-Inventory-0.7.4.md','core/Connector/VmmanagerNetworkDiscovery.php','core/Connector/VmmanagerNetworkStore.php','core/Connector/VmmanagerIpamSync.php','migrations/pgsql/0049_vmmanager_network_discovery.sql','admin/components/VmmanagerNetworkDiscovery.vue','docs/VMmanager-Network-IPAM-0.7.5.md','core/Connector/VmmanagerStorageDiscovery.php','core/Connector/VmmanagerCatalogStore.php','migrations/pgsql/0050_vmmanager_storage_templates.sql','admin/components/VmmanagerCatalogDiscovery.vue','docs/VMmanager-Storage-Templates-0.7.6.md','core/Connector/VmmanagerTaskDiscovery.php','core/Connector/VmmanagerTaskStore.php','migrations/pgsql/0051_vmmanager_task_history.sql','admin/components/VmmanagerTaskHistory.vue','docs/VMmanager-Task-History-0.7.7.md','core/Connector/VmmanagerPowerPolicy.php','migrations/pgsql/0052_vmmanager_safe_actions.sql','tests/vmmanager-power-https-integration.py','tests/vmmanager-power-https.php','tests/vmmanager-power-postgres-integration.php','docs/VMmanager-Safe-Actions-0.7.8.md','admin/pages/vmmanager.vue','admin/components/VmmanagerSyncDashboard.vue','admin/composables/vmmanagerNavigation.ts','admin/composables/vmmanagerSync.ts','admin/tests/vmmanager-navigation-contract.mjs','admin/tests/e2e/vmmanager-admin.spec.ts','tests/vmmanager-admin-fixture-integration.py','docs/VMmanager-Admin-UI-E2E-0.7.9.md','core/Connector/VmmanagerLiveVerifier.php','scripts/verify-vmmanager-live.php','tests/vmmanager-live-acceptance-integration.py','docs/VMmanager-Integration-Stable-0.8.0.md','core/Connector/OsNetworkProfile.php','migrations/pgsql/0053_os_network_profiles.sql','tests/os-network-profile-smoke.php','docs/OS-Network-Connection-Profiles-0.8.1.md','core/Connector/LinuxDiscovery.php','core/Connector/LinuxDiscoveryStore.php','core/Connector/agents/linux_discovery.py','migrations/pgsql/0054_linux_discovery.sql','admin/components/LinuxDiscovery.vue','tests/linux-discovery-integration.py','tests/linux-discovery-smoke.php','tests/linux-discovery-postgres-integration.php','docs/Debian-Ubuntu-Discovery-0.8.2.md','core/Connector/WindowsDiscovery.php','core/Connector/WindowsDiscoveryStore.php','migrations/pgsql/0055_windows_discovery.sql','admin/components/WindowsDiscovery.vue','tests/windows-discovery-smoke.php','tests/windows-discovery-postgres-integration.php','docs/Windows-Discovery-0.8.3.md','core/Connector/RouterOsConnector.php','core/Connector/RouterOsApiClient.php','core/Connector/RouterOsDiscoveryStore.php','migrations/pgsql/0057_routeros_integration.sql','tests/routeros-https-integration.py','tests/routeros-postgres-integration.php','admin/components/RouterOsDiscovery.vue','docs/RouterOS-API-Integration-0.8.5.md','core/Inventory/NetworkObservation.php','core/Inventory/NetworkDiscoveryService.php','core/Inventory/NetworkIpamReconciler.php','migrations/pgsql/0058_network_topology_ipam.sql','admin/components/NetworkDiscoveryTopology.vue','tests/network-discovery-smoke.php','docs/Network-Topology-IPAM-0.8.6.md','core/Connector/NetworkConfigurationBackup.php','core/Connector/NetworkConfigurationBackupStore.php','migrations/pgsql/0060_network_configuration_backup.sql','admin/components/NetworkConfigurationBackup.vue','docs/Network-Configuration-Backup-0.8.8.md','admin/pages/os-network.vue','admin/components/OsNetworkTargetOverview.vue','admin/composables/osNetworkNavigation.ts','admin/tests/os-network-navigation-contract.mjs','admin/tests/e2e/os-network-admin.spec.ts','tests/os-network-admin-fixture-integration.py','docs/OS-Network-Admin-UI-E2E-0.8.9.md','tests/network-configuration-backup-smoke.php','docs/OS-Network-Connectors-Stable-0.9.0.md', 'docs/Reproducible-Build-0.9.1.md', 'core/Update/Maintenance.php', 'core/Update/UpgradeService.php', 'core/Cli/UpgradeCommands.php', 'tests/upgrade-smoke.php', 'tests/upgrade-postgres-integration.php', 'docs/Installation-Upgrade-Migration-0.9.2.md', 'docs/Database-Data-Integrity-0.9.4.md', 'core/Inventory/CmdbRepair.php', 'migrations/pgsql/0062_database_data_integrity.sql', 'migrations/pgsql/0063_runtime_reliability.sql', 'core/Queue/LeaseLost.php', 'tests/runtime-reliability-smoke.php', 'tests/performance-smoke.php', 'scripts/benchmark-postgres.php', 'scripts/benchmark-http.py', 'migrations/pgsql/0064_performance_scalability.sql', 'docs/Performance-Scalability-0.9.6.md', 'docs/Production-Operations-DR-0.9.7.md', 'docs/Full-Platform-Integration-E2E-0.9.8.md','docs/Stable-Core-Release-Candidate-0.9.9.md','docs/Stable-Core-Release-1.0.0.md','scripts/release-distribution.py','scripts/normalize-release-output.py','tests/release-distribution-test.py','tests/normalize-release-output-test.py','core/Storage/LocalStoragePath.php','tests/storage-isolation-smoke.php','scripts/candidate-release.py','tests/candidate-release-test.py', 'tests/platform-http-e2e.py', 'tests/platform-e2e-db.php', 'admin/tests/e2e/preflight.test.mjs', 'core/Backup/ManagedBackup.php', 'core/Backup/BackupStatus.php', 'core/Backup/RecoveryDrill.php', 'core/Observability/ProductionOperations.php', 'tests/production-operations-smoke.php', 'deploy/systemd/cajeer-backup.service', 'deploy/systemd/cajeer-backup.timer', 'deploy/systemd/cajeer-admin.service', 'deploy/php-fpm/cajeer.conf', 'docs/Runtime-Reliability-Recovery-0.9.5.md', 'tests/data-integrity-smoke.php', 'packages/ts-sdk/package-lock.json', 'core/Connector/agents/requirements-linux-py312.lock', 'scripts/verify-dependency-locks.mjs', 'scripts/build-toolchain.sh', 'scripts/install-agent-dependencies.sh', 'scripts/audit-python-lock.py', 'scripts/smoke-admin-build.mjs', 'tests/dependency-locks.test.mjs', 'tests/python-lock-audit-test.py', 'tests/admin-build-smoke.test.mjs', 'tests/sdk-reproducible-build.sh','core/Connector/OsNetworkLiveVerifier.php','scripts/verify-os-network-live.php','tests/os-network-live-acceptance-integration.py','tests/windows-native-agent-integration.py','tests/linux-collect-regression.py','tests/host-transport-stream-regression.py','core/Events/SystemEvent.php','core/Events/SyslogFramer.php','core/Events/SyslogReceiver.php','core/Events/EventStore.php','core/Events/EventDiscovery.php','migrations/pgsql/0059_system_events.sql','admin/components/SystemEvents.vue','docs/Syslog-System-Events-0.8.7.md','tests/system-events-smoke.php','tests/syslog-receiver-integration.py','tests/linux-events-integration.py','core/Connector/SnmpDiscovery.php','core/Connector/SnmpDiscoveryStore.php','migrations/pgsql/0056_snmp_discovery.sql','admin/components/SnmpDiscovery.vue','tests/snmp-discovery-smoke.php','tests/snmp-discovery-postgres-integration.php','docs/Advanced-SNMP-Discovery-0.8.4.md','core/Connector/agents/windows_system.ps1','core/Connector/agents/windows_software.ps1','core/Connector/agents/windows_services.ps1','core/Connector/agents/windows_storage.ps1','core/Connector/agents/windows_network.ps1','core/Connector/agents/windows_updates.ps1'] as $file) {
            $check('source:' . $file, is_file($this->root . '/' . $file) && is_readable($this->root . '/' . $file), 'Required source file is available.');
        }
        // Strict deployment checks are intentionally not bypassed by the kernel's native autoload fallback.
        if ($deployment) {
            $composerLock = $this->json('composer.lock');
            $packageLock = $this->json('admin/package-lock.json');
            $sdkLock = $this->json('packages/ts-sdk/package-lock.json');
            $sdkPackages = $sdkLock['packages'] ?? null;
            $composerPackages = $composerLock['packages'] ?? null;
            $nodePackages = $packageLock['packages'] ?? null;
            $check('composer_lock', is_array($composerPackages) && count($composerPackages) > 0
                && preg_match('/^[a-f0-9]{32}$/D', (string)($composerLock['content-hash'] ?? '')) === 1,
                'A resolved Composer lockfile is required for repeatable installation.');
            $check('npm_lock', is_array($nodePackages) && count($nodePackages) > 1
                && in_array($packageLock['lockfileVersion'] ?? null, [2, 3], true)
                && ($nodePackages['']['version'] ?? null) === $version,
                'A resolved npm lockfile matching the admin package is required.');
            $check('sdk_lock', is_array($sdkPackages) && count($sdkPackages) > 1
                && in_array($sdkLock['lockfileVersion'] ?? null, [2, 3], true)
                && ($sdkPackages['']['version'] ?? null) === $version
                && ($sdkPackages['node_modules/typescript']['version'] ?? null) === ($sdk['devDependencies']['typescript'] ?? null),
                'A resolved SDK lockfile matching the pinned compiler and package is required.');
            // A deployed bundle contains compiled SDK files, not its development compiler.
            $check('sdk_built', $this->read('packages/ts-sdk/dist/index.js') !== null
                && $this->read('packages/ts-sdk/dist/index.js') !== ''
                && $this->read('packages/ts-sdk/dist/index.d.ts') !== null
                && $this->read('packages/ts-sdk/dist/index.d.ts') !== '',
                'Compiled SDK JavaScript and declarations must be present.');
            $check('composer_installed', is_file($this->root . '/vendor/autoload.php'),
                'Composer dependencies must be installed before production rollout.');
            $check('admin_built', is_file($this->root . '/admin/.output/server/index.mjs'),
                'Nuxt production SSR bundle must be built before rollout.');
        }
        return ['ok' => !in_array(false, array_column($checks, 'ok'), true), 'version' => $version, 'checks' => $checks];
    }

    private function read(string $relative): ?string
    {
        $path = $this->root . '/' . $relative;
        if (!is_file($path) || is_link($path) || !is_readable($path)) return null;
        $text = @file_get_contents($path);
        return is_string($text) ? $text : null;
    }

    /** @return array<string,mixed> */
    private function json(string $relative): array
    {
        $text = $this->read($relative);
        if ($text === null) return [];
        try {
            $decoded = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        return is_array($decoded) && !array_is_list($decoded) ? $decoded : [];
    }
}
