-- Domaine 9 : compléments du lot L2 (badges et kiosques), 28 déc. 2026.

-- Badges : identifiant public, auteur de l'émission et suivi d'impression.
ALTER TABLE employee_badges
    ADD COLUMN IF NOT EXISTS public_id   uuid NOT NULL DEFAULT gen_random_uuid(),
    ADD COLUMN IF NOT EXISTS issued_by   bigint REFERENCES users(id),
    ADD COLUMN IF NOT EXISTS print_count smallint NOT NULL DEFAULT 0 CHECK (print_count >= 0);
CREATE UNIQUE INDEX IF NOT EXISTS employee_badges_public_id ON employee_badges (public_id);
CREATE INDEX IF NOT EXISTS employee_badges_org_status ON employee_badges (organization_id, status);

-- Un badge révoqué garde la trace de qui et quand.
ALTER TABLE employee_badges DROP CONSTRAINT IF EXISTS employee_badges_revoked_check;
ALTER TABLE employee_badges ADD CONSTRAINT employee_badges_revoked_check
    CHECK (status <> 'revoked' OR revoked_at IS NOT NULL);

-- Kiosques : auteur de la création ; un kiosque révoqué n'a plus de jeton.
ALTER TABLE devices ADD COLUMN IF NOT EXISTS created_by bigint REFERENCES users(id);
ALTER TABLE devices DROP CONSTRAINT IF EXISTS devices_revoked_token_check;
ALTER TABLE devices ADD CONSTRAINT devices_revoked_token_check
    CHECK (status <> 'revoked' OR (token_hash IS NULL AND revoked_at IS NOT NULL));
CREATE INDEX IF NOT EXISTS devices_org_status ON devices (organization_id, status);

-- Un seul code de jumelage en attente par kiosque.
CREATE UNIQUE INDEX IF NOT EXISTS device_pairing_codes_one_pending
    ON device_pairing_codes (device_id) WHERE used_at IS NULL;
