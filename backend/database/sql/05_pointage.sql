-- Domaine 5 — Pointage
CREATE TABLE work_sessions (
    id                          bigserial PRIMARY KEY,
    organization_id             bigint NOT NULL REFERENCES organizations(id),
    employee_id                 bigint NOT NULL,
    service_date                date NOT NULL,
    work_schedule_id            bigint,
    expected_start              timestamptz,
    expected_end                timestamptz,
    state                       varchar(20) NOT NULL CHECK (state IN ('working','on_break','closed')),
    opened_at                   timestamptz,
    closed_at                   timestamptz,
    late_minutes                integer NOT NULL DEFAULT 0 CHECK (late_minutes >= 0),
    late_over_tolerance_minutes integer NOT NULL DEFAULT 0 CHECK (late_over_tolerance_minutes >= 0),
    early_leave_minutes         integer CHECK (early_leave_minutes >= 0),
    break_minutes               integer,
    net_minutes                 integer,
    is_complete                 boolean NOT NULL DEFAULT false,
    is_off_schedule             boolean NOT NULL DEFAULT false,
    created_at                  timestamptz NOT NULL DEFAULT now(),
    updated_at                  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (employee_id, service_date),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)      REFERENCES employees(organization_id, id),
    FOREIGN KEY (organization_id, work_schedule_id) REFERENCES work_schedules(organization_id, id)
);
CREATE INDEX work_sessions_live ON work_sessions (organization_id, service_date, state);

-- Événement brut : aucune colonne updated_at, aucune modification applicative.
CREATE TABLE attendance_logs (
    id                 bigserial PRIMARY KEY,
    event_uuid         uuid NOT NULL UNIQUE,
    organization_id    bigint NOT NULL REFERENCES organizations(id),
    employee_id        bigint NOT NULL,
    badge_id           bigint NOT NULL,
    device_id          bigint NOT NULL,
    work_session_id    bigint,
    sync_batch_id      bigint,
    event_type         varchar(20) NOT NULL CHECK (event_type IN ('arrival','break_start','break_end','departure')),
    selection_mode     varchar(10) NOT NULL CHECK (selection_mode IN ('auto','manual')),
    occurred_at        timestamptz NOT NULL,
    received_at        timestamptz NOT NULL DEFAULT now(),
    device_sequence    bigint NOT NULL,
    was_offline        boolean NOT NULL,
    registry_stale     boolean NOT NULL DEFAULT false, -- registre local périmé (> 24 h) au moment du pointage
    clock_skew_seconds integer,
    latitude           numeric(9,6) CHECK (latitude  BETWEEN -90  AND 90),
    longitude          numeric(9,6) CHECK (longitude BETWEEN -180 AND 180),
    gps_accuracy_m     numeric(8,2),
    gps_captured_at    timestamptz,
    capture_status     varchar(20) NOT NULL
                       CHECK (capture_status IN ('captured','pending_upload','missing','not_required')),
    processing_status  varchar(20) NOT NULL
                       CHECK (processing_status IN ('accepted','duplicate','conflict','rejected')),
    rejection_reason   varchar(40),
    created_at         timestamptz NOT NULL DEFAULT now(),
    UNIQUE (device_id, device_sequence),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)     REFERENCES employees(organization_id, id),
    FOREIGN KEY (organization_id, badge_id)        REFERENCES employee_badges(organization_id, id),
    FOREIGN KEY (organization_id, device_id)       REFERENCES devices(organization_id, id),
    FOREIGN KEY (organization_id, work_session_id) REFERENCES work_sessions(organization_id, id),
    FOREIGN KEY (organization_id, sync_batch_id)   REFERENCES device_sync_batches(organization_id, id),
    CHECK ((latitude IS NULL) = (longitude IS NULL)),
    CHECK (processing_status <> 'rejected' OR rejection_reason IS NOT NULL)
);
CREATE INDEX attendance_logs_org_time      ON attendance_logs (organization_id, occurred_at DESC);
CREATE INDEX attendance_logs_employee_time ON attendance_logs (employee_id, occurred_at DESC);
CREATE INDEX attendance_logs_device_time   ON attendance_logs (device_id, received_at DESC);
CREATE INDEX attendance_logs_session       ON attendance_logs (work_session_id);

-- Garde-fou en base : l'événement brut ne se modifie pas.
CREATE OR REPLACE FUNCTION forbid_attendance_log_update() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'attendance_logs est immuable : utiliser attendance_adjustments';
END $$;
CREATE TRIGGER attendance_logs_immutable BEFORE UPDATE ON attendance_logs
    FOR EACH ROW EXECUTE FUNCTION forbid_attendance_log_update();

CREATE TABLE attendance_photos (
    id                bigserial PRIMARY KEY,
    organization_id   bigint NOT NULL REFERENCES organizations(id),
    attendance_log_id bigint NOT NULL UNIQUE,
    storage_disk      varchar(20) NOT NULL DEFAULT 'local_private' CHECK (storage_disk IN ('local_private','s3')),
    private_path      varchar(255),
    mime_type         varchar(30) NOT NULL DEFAULT 'image/jpeg',
    size_bytes        integer,
    width             smallint,
    height            smallint,
    sha256            char(64),
    captured_at       timestamptz NOT NULL,
    uploaded_at       timestamptz,
    status            varchar(20) NOT NULL DEFAULT 'pending'
                      CHECK (status IN ('pending','stored','archived','purged')),
    purge_due_at      timestamptz NOT NULL,
    purged_at         timestamptz,
    purged_by         bigint REFERENCES users(id),
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, attendance_log_id) REFERENCES attendance_logs(organization_id, id),
    CHECK (status <> 'purged' OR (private_path IS NULL AND purged_at IS NOT NULL))
);
CREATE INDEX attendance_photos_purge ON attendance_photos (status, purge_due_at);
