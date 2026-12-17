-- No raw OAuth authorization codes, tokens, state or PKCE verifiers are persisted.
-- The encrypted nonce and PKCE verifier are authenticated with APP_KEY-derived AEAD.
CREATE TABLE auth_oidc_transactions (
    state_digest char(64) PRIMARY KEY CHECK (state_digest ~ '^[0-9a-f]{64}$'),
    browser_digest char(64) NOT NULL CHECK (browser_digest ~ '^[0-9a-f]{64}$'),
    issuer text NOT NULL CHECK (octet_length(issuer) BETWEEN 1 AND 2048),
    sealed_payload text NOT NULL CHECK (octet_length(sealed_payload) BETWEEN 40 AND 8192),
    expires_at timestamptz NOT NULL,
    created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX auth_oidc_transactions_expires ON auth_oidc_transactions(expires_at);
