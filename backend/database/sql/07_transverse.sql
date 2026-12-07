-- Domaine 7 — Transverse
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
