-- Domaine 1 — Organisation et accès
CREATE EXTENSION IF NOT EXISTS pgcrypto;   -- gen_random_uuid()
CREATE EXTENSION IF NOT EXISTS btree_gist; -- contrainte EXCLUDE sur les affectations
CREATE EXTENSION IF NOT EXISTS pg_trgm;    -- recherche employés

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
