-- Domaine 10 — Espace plateforme INNOVTECH (superadministrateur).
-- Coordonnées de l'organisation cliente et trace de la suspension.
ALTER TABLE organizations
    ADD COLUMN IF NOT EXISTS city              varchar(100),
    ADD COLUMN IF NOT EXISTS contact_phone     varchar(40),
    ADD COLUMN IF NOT EXISTS suspended_at      timestamptz,
    ADD COLUMN IF NOT EXISTS suspension_reason varchar(500);

ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_suspension_check;
ALTER TABLE organizations ADD CONSTRAINT organizations_suspension_check
    CHECK (status <> 'suspended' OR (suspended_at IS NOT NULL AND suspension_reason IS NOT NULL));

CREATE INDEX IF NOT EXISTS organizations_status ON organizations (status);
