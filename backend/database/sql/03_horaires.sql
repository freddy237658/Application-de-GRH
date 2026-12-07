-- Domaine 3 — Horaires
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
