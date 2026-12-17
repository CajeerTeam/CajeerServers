# CajeerServers 1.0.4 — SkiF4er ID Login

## Scope and implementation

This version adds a **working browser OpenID Connect login** on top of the real network-enabled SkiF4er ID provider from 1.0.3. The backend keeps responsibility for local credentials, user status, RBAC, MFA, cookies and audit. No mock identity provider, synthetic ID token or frontend-provided issuer/subject is accepted by the HTTP routes.

1. Browser opens `GET /api/v1/auth/skif4er/start`. If configured, server obtains OIDC discovery over TLS; creates independent state/nonce/browser binding and PKCE S256 verifier, saves AEAD-encrypted context in PostgreSQL and sends 303 to the pinned authorization endpoint with `__Host-cajeer_oidc` (`Secure; HttpOnly; SameSite=Lax`, max age 300s).
2. SkiF4er ID redirects by GET to `/api/v1/auth/skif4er/callback?code=...&state=...`. PHP extracts browser binding **only from Cookie header**, atomically consumes the state, performs a real HTTPS code exchange and verifies RS256 signature/JWKS, issuer, audience, nonce and token lifetime. Both the authorization code and OIDC state disappear from the URL upon the immediate local redirect. Callback is never logged with token values in application audit.
3. The verified pair `issuer + sub` must already be linked to an **active** local CajeerServers user. Never link by email or trust external roles. Disabled or unlinked accounts are denied with a generic redirect.
4. Without local MFA, the shared `SessionService` issues a new PostgreSQL server session with `auth_method=external`, CSRF and Secure HttpOnly SameSite=Strict cookie. The callback clears transient OIDC cookies and redirects to `/`.
5. With local MFA enabled, a random **independent** ticket, not the proof or tokens, is placed in Secure HttpOnly SameSite=Strict cookie `__Host-cajeer_oidc_mfa`. The proof is AEAD encrypted in PostgreSQL table `auth_oidc_pending_mfa` for up to 180 seconds (bounded by ID Token freshness), no raw ticket is stored. The browser redirects to `/login?skif4er=mfa`. The Nuxt page submits only the local TOTP/recovery `mfa_code` to `POST /api/v1/auth/skif4er/finish`. The server binds to the cookie, serializes attempts with row locks, enforces local 2FA and durable rate limiting, issues exactly one session on success, deletes the pending row and clears the ticket. Wrong MFA can retry at most 5 times before expiration. Independent core consumers still consume a failed assertion once; the bounded pending MFA flow is the only explicit retry path.
6. `POST /api/v1/auth/skif4er/cancel` removes the pending ticket and expires transient cookies. Local email/Argon2id login remains functional and unchanged.

### Routes

| Path | Method | Result |
|---|---|---|
| `/api/v1/auth/skif4er/status` | GET | `{ "enabled": boolean }` without configuration secrets |
| `/api/v1/auth/skif4er/start` | GET | 303 to verified provider; no user-supplied redirect |
| `/api/v1/auth/skif4er/callback` | GET | 303 to local UI; local session or MFA ticket |
| `/api/v1/auth/skif4er/finish` | POST JSON | Session response, Secure cookie and CSRF after local MFA |
| `/api/v1/auth/skif4er/cancel` | POST JSON | 204; pending ticket removed |

## Configure a real provider

Install dependencies and migrate PostgreSQL as required for 1.0.3. Register a confidential OIDC client at the **actual** SkiF4er ID provider with exactly this callback URI:

```dotenv
APP_ENV=production
APP_URL=https://cajeer.example.org
SKIF4ER_ID_ENABLED=true
SKIF4ER_ID_ISSUER=https://id.example.org
SKIF4ER_ID_CLIENT_ID=cajeerservers
SKIF4ER_ID_CLIENT_SECRET_FILE=/etc/cajeer/skif4er-id-secret
SKIF4ER_ID_REDIRECT_URI=https://cajeer.example.org/api/v1/auth/skif4er/callback
SKIF4ER_ID_CA_FILE=
```

These domains are **examples**, not known working endpoints. SkiF4er ID must support OIDC discovery, code flow, PKCE S256, RS256 and `client_secret_basic`. Ensure same-origin routing to the PHP API and Nuxt admin UI over HTTPS. Client secret is an **absolute 0600 file**, never stored in git or returned to the browser. Confirm `php bin/cajeer skif4er:doctor --json` succeeds before allowing login. For external login a real, prelinked user is required: version 1.0.5 will add self-service account linking and provisioning.

### Bootstrap one existing user (operator only)

After verifying a subject identifier in the real SkiF4er ID provider's administration or signed claims, create a private file *outside* the source tree:

```sh
umask 077
printf '%s' 'verified-opaque-subject' > /secure/verified-subject.txt
chmod 600 /secure/verified-subject.txt
php bin/cajeer skif4er:link \
  --user-id=00000000-0000-4000-8000-000000000001 \
  --subject-file=/secure/verified-subject.txt
```

The UUID above is only an example. The command does **not** create a user, confer any roles, accept an external email or bypass existing MFA. It takes issuer from the pinned live configuration and rejects duplicate external identities. Run on a trusted operator host with DB access, and delete the temporary subject file afterward. This command is privileged: do not expose it through HTTP or untrusted CI.

## Update from 1.0.3

1. Keep the **entire** previous 1.0.3 release directory and a tested backup key. Overlay this patch on a copy of that release, preserving relative paths.
2. Stop old workers and web processes; enter maintenance and run the existing offline upgrade using `--previous=/opt/cajeer-releases/1.0.3`, a **new** private backup archive location and an existing protected backup key file.
3. Run `php bin/cajeer release:check --strict --json`, `php bin/cajeer inventory:integrity --json`, verify real PostgreSQL and provider readiness, then exit maintenance. All 66 previous SQL files must match by checksum; migration `0067_skif4er_browser_login.sql` is new.
4. Confirm both local password/TOTP flows and OIDC with linked user (including MFA, cancellations, wrong/expired states, disabled binding, replay, and Redis/storage functionality) using real browsers and a trusted IdP client.

## Tests

```sh
php tests/skif4er-login-smoke.php
php tests/skif4er-oidc-smoke.php
python3 tests/skif4er-oidc-https-integration.py
php tests/auth-smoke.php
php tests/security-smoke.php
php tests/upgrade-smoke.php
php tests/release-smoke.php
# Real PostgreSQL-only; never use a real customer database:
CAJEER_PG_TEST=1 CAJEER_PG_TEST_DATABASE=cajeer_test_oidc_login \
  php tests/skif4er-login-postgres-integration.php
```

A successful source/native test is **not** a production release acceptance. A real SkiF4er ID client ID/secret and provider were not supplied with the repository. No claim is made that an actual hosted SkiF4er ID login has passed. A production Nuxt build, database and Redis integration, browser E2E against a real provider, DR drill, and signed candidate acceptance with 72-hour soak remain mandatory for the stable channel.
