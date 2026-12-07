-- Domaine 4 — Kiosques et synchronisation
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
