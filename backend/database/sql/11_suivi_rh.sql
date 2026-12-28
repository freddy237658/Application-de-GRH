-- Domaine 11 — Suivi RH (lot L4) : identifiants publics et index des files de traitement.
ALTER TABLE attendance_anomalies      ADD COLUMN IF NOT EXISTS public_id uuid NOT NULL DEFAULT gen_random_uuid();
ALTER TABLE attendance_justifications ADD COLUMN IF NOT EXISTS public_id uuid NOT NULL DEFAULT gen_random_uuid();
ALTER TABLE attendance_adjustments    ADD COLUMN IF NOT EXISTS public_id uuid NOT NULL DEFAULT gen_random_uuid();
ALTER TABLE work_sessions             ADD COLUMN IF NOT EXISTS public_id uuid NOT NULL DEFAULT gen_random_uuid();

CREATE UNIQUE INDEX IF NOT EXISTS attendance_anomalies_public_id      ON attendance_anomalies (public_id);
CREATE UNIQUE INDEX IF NOT EXISTS attendance_justifications_public_id ON attendance_justifications (public_id);
CREATE UNIQUE INDEX IF NOT EXISTS attendance_adjustments_public_id    ON attendance_adjustments (public_id);
CREATE UNIQUE INDEX IF NOT EXISTS work_sessions_public_id             ON work_sessions (public_id);

-- Une seule justification en attente par pointage et par motif.
CREATE UNIQUE INDEX IF NOT EXISTS attendance_justifications_one_pending
    ON attendance_justifications (attendance_log_id, kind) WHERE status = 'pending';

-- Une anomalie « session ouverte » ou « pause ouverte » n'est créée qu'une fois par session.
CREATE UNIQUE INDEX IF NOT EXISTS attendance_anomalies_session_once
    ON attendance_anomalies (work_session_id, anomaly_type)
    WHERE anomaly_type IN ('open_session', 'open_break');

-- Une régularisation corrige au plus une fois le même événement source (la dernière décision fait foi).
CREATE INDEX IF NOT EXISTS attendance_adjustments_source ON attendance_adjustments (source_attendance_log_id);
CREATE INDEX IF NOT EXISTS attendance_adjustments_session ON attendance_adjustments (work_session_id);
CREATE INDEX IF NOT EXISTS attendance_anomalies_employee ON attendance_anomalies (employee_id, created_at DESC);
