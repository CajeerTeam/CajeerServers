-- Real OIDC-only account creation: NULL means no local password has ever been set.
-- Never populate an artificial password hash for external-only accounts.
ALTER TABLE users ALTER COLUMN password_hash DROP NOT NULL;

-- Distinguish link intent from login at the *source* OAuth transaction.
-- Expired/deleted secondary link requests must never silently become login.
ALTER TABLE auth_oidc_transactions ADD COLUMN purpose text NOT NULL DEFAULT 'login'
    CHECK (purpose IN ('login','link'));

-- A credential-confirmed session may initiate one browser-bound, one-use link flow.
-- The OIDC transaction separately owns the PKCE verifier/nonce and one-use state.
CREATE TABLE auth_oidc_link_requests (
    state_digest char(64) PRIMARY KEY CHECK (state_digest ~ '^[0-9a-f]{64}$'),
    browser_digest char(64) NOT NULL CHECK (browser_digest ~ '^[0-9a-f]{64}$'),
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    session_id uuid NOT NULL REFERENCES auth_sessions(id) ON DELETE CASCADE,
    expires_at timestamptz NOT NULL,
    created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX auth_oidc_link_expiry_idx ON auth_oidc_link_requests(expires_at);
