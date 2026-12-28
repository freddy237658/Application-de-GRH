<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 12 — Pointage de secours par matricule + code PIN.
 * Le SQL vient de database/sql/12_code_pin.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/12_code_pin.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DELETE FROM failed_attempts WHERE kind = 'pin';
            ALTER TABLE failed_attempts DROP CONSTRAINT failed_attempts_reason_check;
            ALTER TABLE failed_attempts ADD CONSTRAINT failed_attempts_reason_check CHECK (reason IN
                ('unknown','revoked','expired','inactive_employee','other_org','rate_limited','invalid_credentials'));
            ALTER TABLE failed_attempts DROP CONSTRAINT failed_attempts_kind_check;
            ALTER TABLE failed_attempts ADD CONSTRAINT failed_attempts_kind_check CHECK (kind IN ('badge','pairing','login'));
            DELETE FROM attendance_anomalies WHERE anomaly_type = 'pin_punch';
            ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
            ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
                'departure_without_arrival','open_session','open_break','suspicious_clock',
                'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts'));
            ALTER TABLE attendance_logs DROP CONSTRAINT attendance_logs_badge_or_pin;
            ALTER TABLE attendance_logs DROP COLUMN identification_method;
            ALTER TABLE attendance_logs ALTER COLUMN badge_id SET NOT NULL;
            ALTER TABLE organization_settings DROP COLUMN pin_fallback_enabled;
            ALTER TABLE employees DROP CONSTRAINT employees_pin_set;
            ALTER TABLE employees DROP COLUMN pin_locked_until, DROP COLUMN pin_failed_attempts, DROP COLUMN pin_set_at, DROP COLUMN pin_hash;
        SQL);
    }
};
