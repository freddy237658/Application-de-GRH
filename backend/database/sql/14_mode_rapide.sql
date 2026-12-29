-- Domaine 14 — Mode rapide des kiosques (v0.8)
-- Aux heures de pointe, l'action évidente part sans attente et le badge suivant est lu pendant le message.

ALTER TABLE organization_settings
    ADD COLUMN express_mode varchar(10) NOT NULL DEFAULT 'peak' CHECK (express_mode IN ('off','peak','always')),
    -- Plages locales « HH:MM-HH:MM », au fuseau de l'organisation.
    ADD COLUMN express_windows jsonb NOT NULL DEFAULT '["07:30-08:30","16:30-17:30"]'::jsonb
        CHECK (jsonb_typeof(express_windows) = 'array' AND jsonb_array_length(express_windows) <= 6);

-- « Pas moi / annuler » sur la tablette : le pointage brut reste (journal immuable), les RH corrigent.
ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
    'departure_without_arrival','open_session','open_break','suspicious_clock',
    'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts','pin_punch','out_of_zone',
    'disputed_on_kiosk'));
