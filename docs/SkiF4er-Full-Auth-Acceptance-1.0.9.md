# CajeerServers 1.0.9 — Full Auth Integration & Release Candidate

## Scope and implementation

This version implements **executable** release acceptance around the actual 1.0.2–1.0.8 authentication code. There is no new authentication abstraction, unbacked endpoint or placeholder issuer. The existing PostgreSQL session service, OIDC provider, CSRF, local MFA, identity policy and signed candidate distributor remain in production use.

1. `tests/skif4er-oidc-full-postgres.py` starts an ephemeral, real TLS 1.2+ local OpenID Connect server with an RSA-backed JWKS, confidential-client token exchange and PKCE S256 challenge enforcement. `tests/skif4er-oidc-full-postgres.php` exercises the **real** authorization transaction, TLS discovery, signed RSA ID Token, nonce, one-use state, browser binding, persistent external session and denial of invalid/replayed callbacks against disposable PostgreSQL 17/18. This is a deterministic integration test; it **does not** impersonate a deployed SkiF4er ID service.
2. The GitHub CI PostgreSQL 17/18 matrix now runs the live TLS/PostgreSQL journey and all existing SkiF4er browser login, account linking/registration, back-channel SSO logout and identity policy integrations. The database-isolating test runner drops even failed scenarios.
3. `scripts/verify-skif4er-live.php` probes **the deployed instance**, not the source tree, through its `skif4er:doctor --json` command. It verifies the operator-pinned exact external issuer, actual HTTPS discovery/JWKS, signing algorithm and PKCE. The default strict policy requires advertised signed back-channel logout. Local, fixture and reserved hostnames are rejected.
4. `admin/tests/e2e/skif4er-login.spec.ts` performs a **real browser** authorization redirect to the operator's test provider; submits a dedicated linked test user's credentials; completes local TOTP; checks the resulting session's `auth_method=external` and MFA state; and revokes the session via CSRF-protected logout. The test uses provider-specific selectors supplied by the operator, not hardcoded details of the unknown SkiF4er ID login page.
5. The Playwright preflight, report verifier and candidate strict evidence plan require the full test. Missing secrets, tests not run, skipped tests, unexpected suites, or an unreachable issuer cause rejection; none is silently marked successful. The signed release candidate still requires separate deployment, real integrations, capacity verification, disaster-recovery readiness and 72-hour soak.
6. Offline code-only upgrade **1.0.8 → 1.0.9** is supported. All **70** existing PostgreSQL migrations are preserved exactly; no new schema is necessary. Existing users, identities, password hashes, sessions, MFA and RBAC are unaffected by version metadata changes.

## Required external staging setup

The operator must provide a **deployed SkiF4er ID OIDC issuer** and register the staging CajeerServers redirect URI with the provider. Configure the deployed application with `SKIF4ER_ID_ENABLED=true`, the real `SKIF4ER_ID_ISSUER`, `SKIF4ER_ID_CLIENT_ID`, a mode-0600 `SKIF4ER_ID_CLIENT_SECRET_FILE` and the real `SKIF4ER_ID_REDIRECT_URI`. Do not enable `SKIF4ER_ID_TEST_LOOPBACK` in a deployment. Provision a dedicated nonprivileged local test user, link its genuine SkiF4er ID issuer/subject, enable local TOTP and provide only that test account's credentials to the isolated E2E runner. The provider test account must be restricted to staging; do not test against an operator's personal or production account.

In addition to the pre-existing strict release and E2E variables, the acceptance runner **requires**:

```dotenv
CAJEER_SKIF4ER_ACCEPT_ISSUER=https://id.staging.example.org
CAJEER_SKIF4ER_REQUIRE_BACKCHANNEL=1
E2E_SKIF4ER_PROVIDER_ORIGIN=https://id.staging.example.org
E2E_SKIF4ER_USER=isolated-test-account
E2E_SKIF4ER_PASSWORD=<read from private CI secret>
E2E_SKIF4ER_USERNAME_SELECTOR=input[name=username]
E2E_SKIF4ER_PASSWORD_SELECTOR=input[type=password]
E2E_SKIF4ER_SUBMIT_SELECTOR=button[type=submit]
E2E_SKIF4ER_EXPECTED_EMAIL=external-staging@example.org
E2E_SKIF4ER_LOCAL_TOTP_SECRET=<read from private CI secret>
```

All hostnames, selectors and accounts above are **examples**, not actual SkiF4er ID configuration. Do not commit credentials or secrets into source control. The provider's login page may require additional steps (e.g. third-party MFA or captcha); adjust the operator-owned isolated test flow and rerun real browser acceptance rather than bypassing those protections. `CAJEER_SKIF4ER_REQUIRE_BACKCHANNEL=0` permits an explicitly accepted provider that does not advertise back-channel logout, but that deployment must not claim federated back-channel logout support.

## Execution

On the isolated PG17/18 and Redis CI runner, with the normal `CAJEER_PG_TEST_*` environment:

```bash
bash scripts/acceptance-postgres.sh python3 tests/skif4er-oidc-full-postgres.py
bash scripts/acceptance-postgres.sh php tests/skif4er-login-postgres-integration.php
bash scripts/acceptance-postgres.sh php tests/skif4er-accounts-postgres-integration.php
bash scripts/acceptance-postgres.sh php tests/skif4er-sso-postgres-integration.php
bash scripts/acceptance-postgres.sh php tests/skif4er-identity-admin-postgres-integration.php
```

On an actually installed **sealed** staging deployment, after registering SkiF4er ID and providing the previous required capacity/inventory/connector acceptance inputs:

```bash
php scripts/verify-skif4er-live.php /absolute/path/to/sealed-deployment
php scripts/verify-release.php --strict --deployment-root=/absolute/path/to/sealed-deployment
```

The full candidate accept command also validates a matching signed candidate, mandatory evidence plan and 72-hour HTTPS soak. It must not be bypassed to change `release.json` from `development` to `stable`.

## Status / release blockers

The code and deterministic TLS-fixture tests can be exercised without access to the real SkiF4er ID deployment. **Production acceptance is not established by this patch**. Completion requires actual PostgreSQL 17/18 + Redis integration, a reproducible Composer/Nuxt production build, real SkiF4er ID integration, linked browser login + MFA, logout, outage/recovery tests, complete Playwright suite, signed release candidate, DR drill, capacity and 72-hour soak evidence. The strict gate deliberately fails if required infrastructure or data is unavailable. Keep the release channel `development` until independently reviewed evidence is complete.
