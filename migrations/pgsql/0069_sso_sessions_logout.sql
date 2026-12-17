-- Provider session IDs are never stored in cleartext, only SHA-256 digests.
ALTER TABLE auth_sessions ADD COLUMN provider_sid_hash char(64)
    CHECK (provider_sid_hash IS NULL OR provider_sid_hash ~ '^[0-9a-f]{64}$');
CREATE INDEX auth_sessions_provider_sid_idx ON auth_sessions (external_identity_id, provider_sid_hash)
    WHERE external_identity_id IS NOT NULL AND provider_sid_hash IS NOT NULL;

-- Signed OIDC logout tokens are one-use; no raw JWT or jti is stored.
CREATE TABLE auth_oidc_logout_tokens (
    issuer text NOT NULL,
    jti_hash char(64) NOT NULL CHECK (jti_hash ~ '^[0-9a-f]{64}$'),
    expires_at timestamptz NOT NULL,
    PRIMARY KEY (issuer,jti_hash)
);
CREATE INDEX auth_oidc_logout_expiry ON auth_oidc_logout_tokens(expires_at);

-- Prevent a delayed authorization-code callback from resurrecting an ended SSO session.
CREATE TABLE auth_oidc_revoked_sids (
    issuer text NOT NULL,
    sid_hash char(64) NOT NULL CHECK (sid_hash ~ '^[0-9a-f]{64}$'),
    expires_at timestamptz NOT NULL,
    PRIMARY KEY (issuer,sid_hash)
);
CREATE INDEX auth_oidc_revoked_sids_expiry ON auth_oidc_revoked_sids(expires_at);

-- Keep an issuer+subject event watermark to close callback/logout races.
CREATE TABLE auth_oidc_revoked_subjects (
    issuer text NOT NULL,
    subject text NOT NULL,
    logout_issued_at timestamptz NOT NULL,
    expires_at timestamptz NOT NULL,
    PRIMARY KEY (issuer,subject)
);
CREATE INDEX auth_oidc_revoked_subjects_expiry ON auth_oidc_revoked_subjects(expires_at);
