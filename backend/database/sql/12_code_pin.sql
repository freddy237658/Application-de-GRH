-- Domaine 12 — Pointage de secours par matricule + code PIN (badge oublié ou perdu).
-- Le code n'est jamais stocké en clair (empreinte bcrypt) ; blocage après plusieurs erreurs.

ALTER TABLE employees
    ADD COLUMN pin_hash            varchar(255),
    ADD COLUMN pin_set_at          timestamptz,
    ADD COLUMN pin_failed_attempts smallint NOT NULL DEFAULT 0 CHECK (pin_failed_attempts >= 0),
    ADD COLUMN pin_locked_until    timestamptz,
    ADD CONSTRAINT employees_pin_set CHECK ((pin_hash IS NULL) = (pin_set_at IS NULL));

ALTER TABLE organization_settings
    ADD COLUMN pin_fallback_enabled boolean NOT NULL DEFAULT true;

-- Un pointage par code PIN n'a pas de badge : la méthode d'identification est conservée.
ALTER TABLE attendance_logs
    ALTER COLUMN badge_id DROP NOT NULL,
    ADD COLUMN identification_method varchar(10) NOT NULL DEFAULT 'qr'
        CHECK (identification_method IN ('qr','pin','nfc')),
    ADD CONSTRAINT attendance_logs_badge_or_pin CHECK (identification_method = 'pin' OR badge_id IS NOT NULL);

ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
    'departure_without_arrival','open_session','open_break','suspicious_clock',
    'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts','pin_punch'));

ALTER TABLE failed_attempts DROP CONSTRAINT failed_attempts_kind_check;
ALTER TABLE failed_attempts ADD CONSTRAINT failed_attempts_kind_check CHECK (kind IN ('badge','pairing','login','pin'));
ALTER TABLE failed_attempts DROP CONSTRAINT failed_attempts_reason_check;
ALTER TABLE failed_attempts ADD CONSTRAINT failed_attempts_reason_check CHECK (reason IN
    ('unknown','revoked','expired','inactive_employee','other_org','rate_limited','invalid_credentials','wrong_pin','pin_locked','no_pin'));
