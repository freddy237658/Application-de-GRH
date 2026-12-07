-- Domaine 8 : cycle de vie des comptes (invitation, vérification d'e-mail, inscription)
-- Ajouté au lot « authentification admin » (7 déc. 2026), après la conception v0.1.

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS email_verified_at   timestamptz,
    ADD COLUMN IF NOT EXISTS invited_at          timestamptz,
    ADD COLUMN IF NOT EXISTS invited_by_id       bigint,
    ADD COLUMN IF NOT EXISTS password_changed_at timestamptz;

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check;
ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('invited','active','disabled'));

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_invited_by_fk;
ALTER TABLE users ADD CONSTRAINT users_invited_by_fk
    FOREIGN KEY (organization_id, invited_by_id) REFERENCES users(organization_id, id);

-- Comptes existants (créés par INNOVTECH) : adresse considérée comme vérifiée.
UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL AND status <> 'invited';

-- Jetons à usage unique envoyés par e-mail. Seule l'empreinte SHA-256 est stockée.
CREATE TABLE IF NOT EXISTS user_tokens (
    id              bigserial PRIMARY KEY,
    organization_id bigint REFERENCES organizations(id),
    user_id         bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    purpose         varchar(30) NOT NULL CHECK (purpose IN ('invitation','email_verification')),
    token_hash      char(64) NOT NULL UNIQUE,
    expires_at      timestamptz NOT NULL,
    used_at         timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, user_id) REFERENCES users(organization_id, id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS user_tokens_user ON user_tokens (user_id, purpose) WHERE used_at IS NULL;
