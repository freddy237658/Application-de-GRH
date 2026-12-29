-- Domaine 13 — Zone GPS par kiosque (v0.7)
-- La position est celle de la tablette (cahier §4.6). La zone vérifie que le kiosque n'a pas été déplacé.

ALTER TABLE devices
    ADD COLUMN zone_latitude        numeric(9,6) CHECK (zone_latitude  BETWEEN -90  AND 90),
    ADD COLUMN zone_longitude       numeric(9,6) CHECK (zone_longitude BETWEEN -180 AND 180),
    ADD COLUMN zone_radius_m        integer CHECK (zone_radius_m BETWEEN 20 AND 5000),
    ADD COLUMN last_latitude        numeric(9,6) CHECK (last_latitude  BETWEEN -90  AND 90),
    ADD COLUMN last_longitude       numeric(9,6) CHECK (last_longitude BETWEEN -180 AND 180),
    ADD COLUMN last_gps_accuracy_m  numeric(8,2),
    ADD COLUMN last_gps_at          timestamptz,
    ADD CONSTRAINT devices_zone_complete CHECK (
        (zone_latitude IS NULL AND zone_longitude IS NULL AND zone_radius_m IS NULL)
        OR (zone_latitude IS NOT NULL AND zone_longitude IS NOT NULL AND zone_radius_m IS NOT NULL)),
    ADD CONSTRAINT devices_last_position CHECK ((last_latitude IS NULL) = (last_longitude IS NULL));

-- off : pas de contrôle ; warn : pointage accepté + anomalie ; block : refus si la position est hors zone.
ALTER TABLE organization_settings
    ADD COLUMN geofence_policy varchar(10) NOT NULL DEFAULT 'warn' CHECK (geofence_policy IN ('off','warn','block'));

-- Résultat du contrôle, figé au moment du pointage.
ALTER TABLE attendance_logs
    ADD COLUMN zone_status   varchar(12) CHECK (zone_status IN ('inside','outside','no_position','imprecise')),
    ADD COLUMN zone_distance_m integer CHECK (zone_distance_m >= 0);

ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
    'departure_without_arrival','open_session','open_break','suspicious_clock',
    'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts','pin_punch','out_of_zone'));
