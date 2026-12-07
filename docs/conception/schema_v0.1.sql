-- =====================================================================
-- INNOVPOINTAGE — Schéma de référence PostgreSQL 16 — v0.1 (proposition)
-- Accompagne le document « Conception de la base de données (MCD/MLD) v0.1 ».
-- Ce fichier sert à valider le modèle. Les migrations Laravel définitives
-- seront écrites à partir de lui après validation (cahier des charges §11, §16.1).
-- Conventions : bigint en interne, public_id uuid exposé par l'API,
-- timestamptz en UTC, organization_id partout, FK composites (organization_id, id)
-- pour garantir l'isolation entre organisations au niveau de la base.
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS pgcrypto;   -- gen_random_uuid()
CREATE EXTENSION IF NOT EXISTS btree_gist; -- contrainte EXCLUDE sur les affectations
CREATE EXTENSION IF NOT EXISTS pg_trgm;    -- recherche employés

-- ---------------------------------------------------------------------
-- Domaine 1 — Organisation et accès
-- ---------------------------------------------------------------------
CREATE TABLE organizations (
    id          bigserial PRIMARY KEY,
    public_id   uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    name        varchar(150) NOT NULL,
    slug        varchar(80)  NOT NULL UNIQUE,
    logo_path   varchar(255),
    timezone    varchar(64)  NOT NULL DEFAULT 'Africa/Douala',
    locale      varchar(10)  NOT NULL DEFAULT 'fr',
    status      varchar(20)  NOT NULL DEFAULT 'active'
                CHECK (status IN ('active','suspended','archived')),
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE organization_settings (
    id                              bigserial PRIMARY KEY,
    organization_id                 bigint NOT NULL UNIQUE REFERENCES organizations(id),
    late_tolerance_minutes          smallint NOT NULL DEFAULT 10 CHECK (late_tolerance_minutes >= 0),
    early_leave_tolerance_minutes   smallint NOT NULL DEFAULT 10 CHECK (early_leave_tolerance_minutes >= 0),
    early_leave_enabled             boolean  NOT NULL DEFAULT true,
    photo_required                  boolean  NOT NULL DEFAULT true,
    photo_missing_policy            varchar(20) NOT NULL DEFAULT 'keep_with_anomaly'
                                    CHECK (photo_missing_policy IN ('keep_with_anomaly','block')),
    photo_retention_days            smallint NOT NULL DEFAULT 90 CHECK (photo_retention_days > 0),
    gps_enabled                     boolean  NOT NULL DEFAULT true,
    badge_validity_days             smallint CHECK (badge_validity_days > 0),
    offline_queue_limit             smallint NOT NULL DEFAULT 100,
    offline_queue_warning           smallint NOT NULL DEFAULT 80,
    registry_ttl_hours              smallint NOT NULL DEFAULT 24,
    clock_skew_threshold_seconds    smallint NOT NULL DEFAULT 120,
    open_session_alert_hours        smallint NOT NULL DEFAULT 14,
    break_on_departure_policy       varchar(20) NOT NULL DEFAULT 'require_close'
                                    CHECK (break_on_departure_policy IN ('require_close','auto_close')),
    sound_enabled                   boolean NOT NULL DEFAULT true,
    extra                           jsonb   NOT NULL DEFAULT '{}'::jsonb,
    created_at                      timestamptz NOT NULL DEFAULT now(),
    updated_at                      timestamptz NOT NULL DEFAULT now(),
    CHECK (offline_queue_warning < offline_queue_limit)
);

-- employee_id est ajouté après la création de employees (lien circulaire facultatif).
CREATE TABLE users (
    id              bigserial PRIMARY KEY,
    public_id       uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id bigint REFERENCES organizations(id),
    name            varchar(150) NOT NULL,
    email           varchar(190) NOT NULL,
    password        varchar(255) NOT NULL,
    role            varchar(30)  NOT NULL CHECK (role IN ('org_admin','hr','platform_operator')),
    status          varchar(20)  NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
    remember_token  varchar(100),
    last_login_at   timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    CHECK ((role = 'platform_operator') = (organization_id IS NULL)),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX users_email_unique ON users (lower(email));

-- ---------------------------------------------------------------------
-- Domaine 2 — Structure RH
-- ---------------------------------------------------------------------
CREATE TABLE departments (
    id                  bigserial PRIMARY KEY,
    public_id           uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id     bigint NOT NULL REFERENCES organizations(id),
    name                varchar(120) NOT NULL,
    code                varchar(20)  NOT NULL,
    description         text,
    responsible_user_id bigint,
    status              varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, code),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, responsible_user_id) REFERENCES users(organization_id, id)
);

CREATE TABLE employees (
    id              bigserial PRIMARY KEY,
    public_id       uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    department_id   bigint,
    employee_number varchar(30)  NOT NULL,
    first_name      varchar(80)  NOT NULL,
    last_name       varchar(80)  NOT NULL,
    photo_path      varchar(255),
    email           varchar(190),
    phone           varchar(30),
    job_title       varchar(120),
    hire_date       date,
    status          varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    deactivated_at  timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, employee_number),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, department_id) REFERENCES departments(organization_id, id),
    CHECK ((status = 'inactive') = (deactivated_at IS NOT NULL))
);
CREATE INDEX employees_org_status_dept ON employees (organization_id, status, department_id);
CREATE INDEX employees_search_trgm ON employees
    USING gin ((employee_number || ' ' || first_name || ' ' || last_name) gin_trgm_ops);

ALTER TABLE users ADD COLUMN employee_id bigint;
ALTER TABLE users ADD FOREIGN KEY (organization_id, employee_id) REFERENCES employees(organization_id, id);

CREATE TABLE employee_badges (
    id                bigserial PRIMARY KEY,
    organization_id   bigint NOT NULL REFERENCES organizations(id),
    employee_id       bigint NOT NULL,
    badge_number      varchar(30) NOT NULL,
    token_hash        char(64)    NOT NULL UNIQUE,   -- SHA-256 du jeton QR, jamais le jeton brut
    status            varchar(20) NOT NULL DEFAULT 'active'
                      CHECK (status IN ('active','revoked','expired','replaced')),
    issued_at         timestamptz NOT NULL DEFAULT now(),
    expires_at        timestamptz,
    revoked_at        timestamptz,
    revoked_by        bigint REFERENCES users(id),
    revocation_reason varchar(255),
    printed_at        timestamptz,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, badge_number),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees(organization_id, id),
    CHECK (expires_at IS NULL OR expires_at > issued_at)
);
CREATE UNIQUE INDEX employee_badges_one_active ON employee_badges (employee_id) WHERE status = 'active';

-- ---------------------------------------------------------------------
-- Domaine 3 — Horaires
-- ---------------------------------------------------------------------
CREATE TABLE work_schedules (
    id               bigserial PRIMARY KEY,
    public_id        uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id  bigint NOT NULL REFERENCES organizations(id),
    name             varchar(120) NOT NULL,
    description      text,
    crosses_midnight boolean NOT NULL DEFAULT false,
    status           varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    created_at       timestamptz NOT NULL DEFAULT now(),
    updated_at       timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, name),
    UNIQUE (organization_id, id)
);

CREATE TABLE work_schedule_days (
    id                            bigserial PRIMARY KEY,
    work_schedule_id              bigint NOT NULL REFERENCES work_schedules(id) ON DELETE CASCADE,
    weekday                       smallint NOT NULL CHECK (weekday BETWEEN 1 AND 7), -- ISO : 1 = lundi
    start_time                    time NOT NULL,
    end_time                      time NOT NULL,
    late_tolerance_minutes        smallint CHECK (late_tolerance_minutes >= 0),
    early_leave_tolerance_minutes smallint CHECK (early_leave_tolerance_minutes >= 0),
    created_at                    timestamptz NOT NULL DEFAULT now(),
    updated_at                    timestamptz NOT NULL DEFAULT now(),
    UNIQUE (work_schedule_id, weekday),
    CHECK (start_time <> end_time)
);

CREATE TABLE work_schedule_breaks (
    id                   bigserial PRIMARY KEY,
    work_schedule_day_id bigint NOT NULL REFERENCES work_schedule_days(id) ON DELETE CASCADE,
    start_time           time NOT NULL,
    end_time             time NOT NULL,
    is_paid              boolean NOT NULL DEFAULT false,
    created_at           timestamptz NOT NULL DEFAULT now(),
    updated_at           timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE employee_schedule_assignments (
    id               bigserial PRIMARY KEY,
    organization_id  bigint NOT NULL REFERENCES organizations(id),
    employee_id      bigint NOT NULL,
    work_schedule_id bigint NOT NULL,
    effective_from   date NOT NULL,
    effective_to     date,
    assigned_by      bigint REFERENCES users(id),
    created_at       timestamptz NOT NULL DEFAULT now(),
    updated_at       timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, employee_id)      REFERENCES employees(organization_id, id),
    FOREIGN KEY (organization_id, work_schedule_id) REFERENCES work_schedules(organization_id, id),
    CHECK (effective_to IS NULL OR effective_to >= effective_from),
    EXCLUDE USING gist (
        employee_id WITH =,
        daterange(effective_from, effective_to, '[]') WITH &&
    )
);

-- ---------------------------------------------------------------------
-- Domaine 4 — Kiosques et synchronisation
-- ---------------------------------------------------------------------
CREATE TABLE devices (
    id                      bigserial PRIMARY KEY,
    public_id               uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id         bigint NOT NULL REFERENCES organizations(id),
    name                    varchar(120) NOT NULL,
    location_label          varchar(150),
    token_hash              char(64) UNIQUE,
    status                  varchar(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','active','revoked')),
    app_version             varchar(20),
    last_seen_at            timestamptz,
    last_known_queue_size   smallint,
    last_clock_skew_seconds integer,
    paired_at               timestamptz,
    revoked_at              timestamptz,
    revoked_by              bigint REFERENCES users(id),
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    CHECK (status <> 'active' OR token_hash IS NOT NULL)
);

CREATE TABLE device_pairing_codes (
    id              bigserial PRIMARY KEY,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    device_id       bigint NOT NULL,
    code_hash       char(64) NOT NULL UNIQUE,
    expires_at      timestamptz NOT NULL,
    used_at         timestamptz,
    created_by      bigint NOT NULL REFERENCES users(id),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, device_id) REFERENCES devices(organization_id, id)
);

CREATE TABLE device_sync_batches (
    id              bigserial PRIMARY KEY,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    device_id       bigint NOT NULL,
    batch_uuid      uuid NOT NULL UNIQUE,
    received_at     timestamptz NOT NULL DEFAULT now(),
    events_count    smallint NOT NULL DEFAULT 0,
    accepted_count  smallint NOT NULL DEFAULT 0,
    duplicate_count smallint NOT NULL DEFAULT 0,
    conflict_count  smallint NOT NULL DEFAULT 0,
    rejected_count  smallint NOT NULL DEFAULT 0,
    status          varchar(20) NOT NULL DEFAULT 'processing'
                    CHECK (status IN ('processing','processed','partial','failed')),
    error_summary   jsonb,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, device_id) REFERENCES devices(organization_id, id)
);

CREATE TABLE failed_attempts (
    id              bigserial PRIMARY KEY,
    organization_id bigint REFERENCES organizations(id),
    device_id       bigint REFERENCES devices(id),
    kind            varchar(20) NOT NULL CHECK (kind IN ('badge','pairing','login')),
    fingerprint     char(64) NOT NULL,
    reason          varchar(40) NOT NULL CHECK (reason IN
                    ('unknown','revoked','expired','inactive_employee','other_org','rate_limited','invalid_credentials')),
    occurred_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX failed_attempts_device_time ON failed_attempts (device_id, occurred_at);
CREATE INDEX failed_attempts_fp_time     ON failed_attempts (fingerprint, occurred_at);

-- ---------------------------------------------------------------------
-- Domaine 5 — Pointage
-- ---------------------------------------------------------------------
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
CREATE FUNCTION forbid_attendance_log_update() RETURNS trigger LANGUAGE plpgsql AS $$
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

-- ---------------------------------------------------------------------
-- Domaine 6 — Suivi RH
-- ---------------------------------------------------------------------
CREATE TABLE attendance_anomalies (
    id                bigserial PRIMARY KEY,
    organization_id   bigint NOT NULL REFERENCES organizations(id),
    employee_id       bigint,
    attendance_log_id bigint,
    work_session_id   bigint,
    device_id         bigint,
    anomaly_type      varchar(40) NOT NULL CHECK (anomaly_type IN (
                        'departure_without_arrival','open_session','open_break','suspicious_clock',
                        'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts')),
    severity          varchar(10) NOT NULL DEFAULT 'medium' CHECK (severity IN ('low','medium','high')),
    status            varchar(20) NOT NULL DEFAULT 'open' CHECK (status IN ('open','in_progress','resolved','ignored')),
    details           jsonb,
    resolved_by       bigint REFERENCES users(id),
    resolved_at       timestamptz,
    resolution_note   text,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, employee_id)       REFERENCES employees(organization_id, id),
    FOREIGN KEY (organization_id, attendance_log_id) REFERENCES attendance_logs(organization_id, id),
    FOREIGN KEY (organization_id, work_session_id)   REFERENCES work_sessions(organization_id, id),
    FOREIGN KEY (organization_id, device_id)         REFERENCES devices(organization_id, id),
    CHECK (status NOT IN ('resolved','ignored')
           OR (resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND resolution_note IS NOT NULL))
);
CREATE INDEX attendance_anomalies_queue ON attendance_anomalies (organization_id, status, anomaly_type);

CREATE TABLE attendance_justifications (
    id                bigserial PRIMARY KEY,
    organization_id   bigint NOT NULL REFERENCES organizations(id),
    attendance_log_id bigint NOT NULL,
    kind              varchar(20) NOT NULL CHECK (kind IN ('late','early_leave','absence','other')),
    reason            text NOT NULL,
    channel           varchar(20) NOT NULL DEFAULT 'oral' CHECK (channel IN ('oral','written','email','other')),
    status            varchar(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','justified','rejected')),
    recorded_by       bigint NOT NULL REFERENCES users(id),
    reviewed_by       bigint REFERENCES users(id),
    reviewed_at       timestamptz,
    decision_note     text,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, attendance_log_id) REFERENCES attendance_logs(organization_id, id),
    CHECK (status = 'pending' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL))
);
CREATE INDEX attendance_justifications_queue ON attendance_justifications (organization_id, status);

CREATE TABLE attendance_reviews (
    id              bigserial PRIMARY KEY,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    subject_type    varchar(40) NOT NULL CHECK (subject_type IN ('attendance_log','anomaly','justification','adjustment')),
    subject_id      bigint NOT NULL,
    reviewer_id     bigint NOT NULL REFERENCES users(id),
    action          varchar(20) NOT NULL CHECK (action IN ('viewed','approved','rejected','resolved','ignored','commented')),
    comment         text,
    created_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX attendance_reviews_subject ON attendance_reviews (subject_type, subject_id);

CREATE TABLE attendance_adjustments (
    id                       bigserial PRIMARY KEY,
    organization_id          bigint NOT NULL REFERENCES organizations(id),
    employee_id              bigint NOT NULL,
    work_session_id          bigint,
    source_attendance_log_id bigint,
    service_date             date NOT NULL,
    event_type               varchar(20) NOT NULL CHECK (event_type IN ('arrival','break_start','break_end','departure')),
    original_time            timestamptz,
    corrected_time           timestamptz NOT NULL,
    reason                   text NOT NULL CHECK (length(trim(reason)) > 0),
    author_id                bigint NOT NULL REFERENCES users(id),
    approval_state           varchar(20) NOT NULL DEFAULT 'applied' CHECK (approval_state IN ('applied','pending','rejected')),
    created_at               timestamptz NOT NULL DEFAULT now(),
    updated_at               timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, employee_id)              REFERENCES employees(organization_id, id),
    FOREIGN KEY (organization_id, work_session_id)          REFERENCES work_sessions(organization_id, id),
    FOREIGN KEY (organization_id, source_attendance_log_id) REFERENCES attendance_logs(organization_id, id)
);
CREATE INDEX attendance_adjustments_employee_date ON attendance_adjustments (employee_id, service_date);

-- ---------------------------------------------------------------------
-- Domaine 7 — Transverse
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id                bigserial PRIMARY KEY,
    organization_id   bigint NOT NULL REFERENCES organizations(id),
    user_id           bigint,
    type              varchar(40) NOT NULL CHECK (type IN
                      ('late','early_leave','anomaly','device_offline','storage','photo_retention')),
    payload           jsonb NOT NULL,
    deduplication_key varchar(120) NOT NULL,
    emailed_at        timestamptz,
    read_at           timestamptz,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, deduplication_key),
    FOREIGN KEY (organization_id, user_id) REFERENCES users(organization_id, id)
);

CREATE TABLE audit_logs (
    id              bigserial PRIMARY KEY,
    organization_id bigint REFERENCES organizations(id),
    actor_type      varchar(20) NOT NULL CHECK (actor_type IN ('user','device','system','operator')),
    actor_id        bigint,
    action          varchar(60) NOT NULL,
    entity_type     varchar(40),
    entity_id       bigint,
    before          jsonb,
    after           jsonb,
    ip_address      inet,
    user_agent      varchar(255),
    context         jsonb,
    created_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_logs_org_time ON audit_logs (organization_id, created_at DESC);
CREATE INDEX audit_logs_entity   ON audit_logs (entity_type, entity_id);

CREATE TABLE photo_archives (
    id              bigserial PRIMARY KEY,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    archive_path    varchar(255),
    period_from     date NOT NULL,
    period_to       date NOT NULL,
    status          varchar(20) NOT NULL DEFAULT 'building' CHECK (status IN ('building','ready','expired','deleted')),
    created_by      bigint NOT NULL REFERENCES users(id),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    CHECK (period_to >= period_from)
);

CREATE TABLE photo_archive_items (
    id                  bigserial PRIMARY KEY,
    organization_id     bigint NOT NULL,
    photo_archive_id    bigint NOT NULL,
    attendance_photo_id bigint NOT NULL,
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (photo_archive_id, attendance_photo_id),
    FOREIGN KEY (organization_id, photo_archive_id)    REFERENCES photo_archives(organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, attendance_photo_id) REFERENCES attendance_photos(organization_id, id)
);

CREATE TABLE report_exports (
    id              bigserial PRIMARY KEY,
    public_id       uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,
    organization_id bigint NOT NULL REFERENCES organizations(id),
    requested_by    bigint NOT NULL,
    report_type     varchar(30) NOT NULL CHECK (report_type IN
                    ('daily','weekly','monthly','employee','department','late','early_leave','anomalies','adjustments','raw')),
    format          varchar(10) NOT NULL CHECK (format IN ('pdf','xlsx','csv','zip')),
    filters         jsonb NOT NULL DEFAULT '{}'::jsonb,
    includes_photos boolean NOT NULL DEFAULT false,
    file_path       varchar(255),
    status          varchar(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','ready','failed','expired')),
    expires_at      timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (organization_id, requested_by) REFERENCES users(organization_id, id),
    CHECK (NOT includes_photos OR format = 'zip')
);
