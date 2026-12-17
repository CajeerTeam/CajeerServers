# CajeerServers 1.1.0 — Additional Auth: SkiF4er ID

## Scope

This version completes the **executable release paths** for SkiF4er ID authentication, including offline upgrade from 1.0.9, pinned sealed-deployment OIDC acceptance, browser staging input wiring, and signed stable distribution. The actual authentication core, local MFA, OIDC token verification, session revocation, linking, administrative policies and recovery were implemented in versions 1.0.2–1.0.9 and remain operational, rather than replaced by contracts or parallel placeholders.

**Source channel remains `development` until real, independently verified acceptance has passed.** The immutable release-candidate archive is not modified after signing. The separate, cryptographically signed `stable-approval.json` is the authoritative stable publication decision. The `release.json` inside the immutable candidate describes its source channel, not a forged production acceptance result.

## Production code changes

1. `UpgradeService` supports **only 1.0.9 → 1.1.0**, verifies all 70 unchanged migration checksums and installation identity, creates a fresh encrypted backup, runs schema verification, and preserves local/external accounts, sessions, MFA, audit, RBAC and Vault. Previously completed upgrade journals remain archived.
2. `release-distribution.py` accepts 1.1.0 candidates and still refuses publication without exact candidate identity, 72-hour soak, matching strict evidence, capacity/DR/security/compatibility approvals and trusted release public-key verification. `stage` is for testing only; `publish` and `install` require an independently signed approval.
3. `verify-skif4er-live.php` requires a **trusted SHA-256 candidate ID** and exact operator-pinned issuer, rejects reserved fixture hosts, verifies every deployed file from the sealed candidate before running deployed code, invokes OIDC diagnostics under a hard process deadline, and checks discovery/JWKS/PKCE/signing algorithm/back-channel support without exposing secrets in logs.
4. `.github/workflows/e2e-staging.yml` now supplies the required *real* provider origin, pinned issuer, isolated test-user credentials, TOTP secret and browser selectors to Playwright from workflow inputs, environment variables and GitHub Actions secrets. Missing secrets cause failure, not skipped tests.
5. Browser E2E preflight requires the same pinned provider origin used by release acceptance and tests the actual `/api/v1/auth/skif4er/status` policy. Disabled external login blocks the E2E suite before destructive tests begin.
6. Existing OIDC and production workflows are preserved; 1.1.0 adds no arbitrary new HTTP endpoints or unrelated database migrations.

## Configure a **disposable** staging acceptance environment

- Deploy the **sealed** 1.1.0 candidate separately from source, connected to disposable PostgreSQL 17/18, Redis and an isolated Vault/storage environment. Never run destructive tests against production user data.
- Register the real HTTPS callback and back-channel logout URLs at the actual SkiF4er ID issuer. Set `SKIF4ER_ID_ENABLED=true`, `SKIF4ER_ID_ISSUER`, `SKIF4ER_ID_CLIENT_ID`, private `SKIF4ER_ID_CLIENT_SECRET_FILE` (0600), `SKIF4ER_ID_REDIRECT_URI` and any private CA bundle as appropriate.
- Create a dedicated, unprivileged user already linked to the real issuer+subject with local TOTP enabled; provide separate staging login credentials, its TOTP seed and provider-specific selectors through **private CI secrets**, not the source tree.
- In the `e2e-staging.yml` workflow dispatch, set `base_url`, `candidate_id`, connector fixture inputs, `skif4er_issuer` (exact issuer URL), `skif4er_provider_origin` (the issuer's HTTPS origin) and `confirm_disposable_environment=true`.
- Configure GitHub environment `inventory-e2e-staging` with the existing admin secrets plus `E2E_SKIF4ER_USER`, `E2E_SKIF4ER_PASSWORD`, `E2E_SKIF4ER_LOCAL_TOTP_SECRET` as secrets and `E2E_SKIF4ER_EXPECTED_EMAIL`, `E2E_SKIF4ER_USERNAME_SELECTOR`, `E2E_SKIF4ER_PASSWORD_SELECTOR`, `E2E_SKIF4ER_SUBMIT_SELECTOR` as variables.

## Build and independent acceptance

```sh
php scripts/verify-release.php
bash scripts/build-release.sh
python3 scripts/candidate-release.py seal
# Save the candidate ID (SHA-256 of .release-candidate.json) independently.
python3 scripts/release-distribution.py stage \
  --directory=storage/tmp/candidate --destination=/releases/cajeer-1.1.0-staging \
  --expected-id="$CAJEER_CANDIDATE_ID"

# Configure /releases/cajeer-1.1.0-staging/.env with real isolated staging secrets.
export CAJEER_SKIF4ER_ACCEPT_ISSUER='https://actual-issuer.example.org'
# Set actual issuer, candidate ID, PostgreSQL/Redis acceptance vars and complete E2E config.
php scripts/verify-skif4er-live.php /releases/cajeer-1.1.0-staging
php scripts/verify-release.php --strict --deployment-root=/releases/cajeer-1.1.0-staging
python3 scripts/candidate-release.py accept \
  --root=. --manifest=storage/tmp/candidate/.release-candidate.json \
  --deployment-root=/releases/cajeer-1.1.0-staging \
  --report=/secure/acceptance.json
```

The `accept` command **really runs** the full strict verification, capacity tests and 72-hour HTTPS soak. It does not accept a pre-created fabricated success file. Only after independent reviews can a release operator produce a signed `stable-approval.json` tied to the exact acceptance SHA-256 and candidate ID, using an independently held private signing key. Never commit that key or pre-sign approval.

With the resulting real `acceptance.json`, approval and signature placed beside the sealed candidate files:

```sh
python3 scripts/release-distribution.py publish \
  --directory=/secure/accepted-candidate --destination=/releases/cajeer-1.1.0-stable \
  --expected-id="$CAJEER_CANDIDATE_ID" --public-key=/secure/trusted-release-public.pem
python3 scripts/release-distribution.py install \
  --directory=/releases/cajeer-1.1.0-stable --destination=/opt/cajeer-releases/1.1.0 \
  --expected-id="$CAJEER_CANDIDATE_ID" --public-key=/secure/trusted-release-public.pem
```

`install` creates a **new immutable code directory**. It does not import environment secrets, replace an installed database or switch active traffic on its own. For an existing installation, complete the documented offline upgrade and verify readiness before operator-controlled traffic cutover.

## Verification and release blockers

Native smoke tests and deterministic TLS fixtures do **not** prove that an actual SkiF4er ID environment or PostgreSQL/Redis services pass. A stable public release additionally needs successful PostgreSQL integration, real OIDC login and MFA via Playwright, provider outage/recovery tests, Nuxt production build, DR, capacity, deployment integrity and a continuous 72-hour soak with independently signed approval. In absence of these requirements, the correct state is **1.1.0 candidate / development**, not a signed stable public release.
