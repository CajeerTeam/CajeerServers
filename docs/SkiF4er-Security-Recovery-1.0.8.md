# CajeerServers 1.0.8 — Security & Recovery

## Исполняемые изменения

- OIDC network client pins the selected DNS IP at the TLS socket, while validating the original hostname as TLS `peer_name`/SNI. Every resolved A/AAAA address must be public; any private/reserved answer fails closed. HTTP redirects, proxies, compressed responses and oversized messages are refused. Framing supports bounded `Content-Length` and `chunked` HTTP/1.1 responses.
- Existing `security:prune --days=7 --apply` now also reclaims expired OIDC transaction, MFA, link, logout replay and SSO revocation records (bounded retention). `audit_log` remains untouched.
- An explicit **local test only** option (`APP_ENV=local`, `SKIF4ER_ID_TEST_LOOPBACK=true` **and** a trusted `SKIF4ER_ID_CA_FILE`) permits `https://localhost` TLS fixtures. Never set the test switch in a deployed production instance.
- Real PostgreSQL rate-limits bound authorization-start (20 requests per 15 min/IP/purpose) and OIDC callback (60 requests per 15 min/IP) independently. Limit accounting is committed even if the provider is unavailable. Existing account/MFA/login throttles remain in effect. Client IP is read only from `REMOTE_ADDR`.
- Offline operator recovery uses the actual administrator user record and Argon2id. Requires maintenance mode, completed upgrade, installed system, existing `administrator` role, private absolute password file and an exclusive maintenance lock. A successful operation rotates password, reactivates the administrator, disables all linked external identities, revokes browser sessions, API tokens, sensitive delegated grants and pending links, and writes a security audit event. Optional TOTP reset additionally invalidates TOTP secrets and recovery codes; two explicit flags required.
- The network/provider outage is not a reason to grant external roles or bypass local MFA. A separate local administrative credential is retained and recovery is available without the IdP.

## Offline recovery procedure

1. On a console/local SSH session, perform an encrypted application + PostgreSQL backup **before** mutation. Review the offline operator and administrator UUID independently.
2. Stop web/worker processes, enter maintenance mode:
   `php bin/cajeer maintenance:enable`
3. Create an absolute path password file with mode `0600` (at least 16 characters, not a symlink/hardlink). Avoid passing password contents as CLI arguments or environment variables.
4. Execute:
   `php bin/cajeer auth:recover-local --user-id=UUID --password-file=/secure/recovery-password`
   If local TOTP and recovery codes are irretrievably lost, explicitly use **both** `--reset-mfa --acknowledge-mfa-loss`.
5. Erase the password file securely according to the host's storage policy; review audit event `auth.local.offline_recovery`, re-enroll MFA if reset, verify local login, review disabled external bindings and re-enable them individually only after investigation.
6. Run release/DB integrity and readiness checks; take out of maintenance only after the outcome is confirmed (`php bin/cajeer maintenance:disable`).

Recovery intentionally has no HTTP endpoint, anonymous token, default password, external email matching or automatic privilege assignment. Reset is restricted to *existing* administrators and does not manufacture an administrator role. If no qualifying local administrator exists, restore a verified backup and follow the operator incident-response procedure.

## Checks

```
php tests/skif4er-security-recovery-smoke.php
python3 tests/skif4er-oidc-https-integration.py
php tests/upgrade-smoke.php
php scripts/verify-release.php
```

Full PostgreSQL exercises require `pdo_pgsql`, a disposable `cajeer_test_*` database and an isolated runner. Production acceptance additionally requires actual SkiF4er ID discovery/key rotation, failed-provider recovery, UI and 72-hour soak, and successful strict candidate signing. The local fixture is **not** evidence of integration with the live SkiF4er ID provider.
