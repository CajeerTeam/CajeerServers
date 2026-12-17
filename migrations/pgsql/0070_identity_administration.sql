-- Durable single-provider policy, updated only by administrators with step-up MFA.
-- Operational defaults retain pre-1.0.7 behavior; env SKIF4ER_ID_* remains upper bound.
CREATE TABLE auth_identity_policy (
    id smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    external_login_enabled boolean NOT NULL DEFAULT true,
    linking_enabled boolean NOT NULL DEFAULT true,
    registration_enabled boolean NOT NULL DEFAULT false,
    updated_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    updated_by uuid REFERENCES users(id) ON DELETE SET NULL
);
INSERT INTO auth_identity_policy(id,external_login_enabled,linking_enabled,registration_enabled)
VALUES (1,true,true,false);

INSERT INTO permissions(scope,description) VALUES
    ('security.identities.read','Read external identity bindings and provider state'),
    ('security.identities.manage','Disable and unlink verified external identities'),
    ('security.identity_policy.manage','Manage external authentication security policy')
ON CONFLICT(scope) DO NOTHING;
INSERT INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'administrator' AND p.scope IN
    ('security.identities.read','security.identities.manage','security.identity_policy.manage')
ON CONFLICT DO NOTHING;
CREATE INDEX auth_external_identities_admin_idx ON auth_external_identities(created_at DESC,id DESC);
