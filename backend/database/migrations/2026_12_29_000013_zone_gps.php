<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 13 — Zone GPS par kiosque.
 * Le SQL vient de database/sql/13_zone_gps.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/13_zone_gps.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DELETE FROM attendance_anomalies WHERE anomaly_type = 'out_of_zone';
            ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
            ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
                'departure_without_arrival','open_session','open_break','suspicious_clock',
                'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts','pin_punch'));
            ALTER TABLE attendance_logs DROP COLUMN zone_distance_m, DROP COLUMN zone_status;
            ALTER TABLE organization_settings DROP COLUMN geofence_policy;
            ALTER TABLE devices DROP CONSTRAINT devices_last_position, DROP CONSTRAINT devices_zone_complete,
                DROP COLUMN last_gps_at, DROP COLUMN last_gps_accuracy_m, DROP COLUMN last_longitude, DROP COLUMN last_latitude,
                DROP COLUMN zone_radius_m, DROP COLUMN zone_longitude, DROP COLUMN zone_latitude;
        SQL);
    }
};
