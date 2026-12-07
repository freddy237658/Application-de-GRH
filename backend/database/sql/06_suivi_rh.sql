-- Domaine 6 — Suivi RH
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
