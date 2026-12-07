-- Domaine 2 — Structure RH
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
