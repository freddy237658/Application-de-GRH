<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 14 — Mode rapide des kiosques.
 * Le SQL vient de database/sql/14_mode_rapide.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/14_mode_rapide.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DELETE FROM attendance_anomalies WHERE anomaly_type = 'disputed_on_kiosk';
            ALTER TABLE attendance_anomalies DROP CONSTRAINT attendance_anomalies_anomaly_type_check;
            ALTER TABLE attendance_anomalies ADD CONSTRAINT attendance_anomalies_anomaly_type_check CHECK (anomaly_type IN (
                'departure_without_arrival','open_session','open_break','suspicious_clock',
                'sync_conflict','missing_photo','suspicious_badge','off_schedule','invalid_attempts','pin_punch','out_of_zone'));
            ALTER TABLE organization_settings DROP COLUMN express_windows, DROP COLUMN express_mode;
        SQL);
    }
};
