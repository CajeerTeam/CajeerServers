-- A verified external identity may require local MFA before a local session is issued.
-- No OIDC authorization code, access token, ID token, raw browser ticket or TOTP is stored.
-- Ticket is browser-bound and randomly generated; payload authenticated with APP_KEY AEAD.
CREATE TABLE auth_oidc_pending_mfa (
    ticket_digest char(64) PRIMARY KEY CHECK (ticket_digest ~ '^[0-9a-f]{64}$'),
    sealed_identity text NOT NULL CHECK (octet_length(sealed_identity) BETWEEN 40 AND 8192),
    attempts integer NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    expires_at timestamptz NOT NULL,
    created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX auth_oidc_pending_mfa_expires ON auth_oidc_pending_mfa(expires_at);
