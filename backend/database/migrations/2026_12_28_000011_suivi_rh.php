<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 11 — Suivi RH (lot L4).
 * Le SQL vient de database/sql/11_suivi_rh.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/11_suivi_rh.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS attendance_anomalies_employee;
            DROP INDEX IF EXISTS attendance_adjustments_session;
            DROP INDEX IF EXISTS attendance_adjustments_source;
            DROP INDEX IF EXISTS attendance_anomalies_session_once;
            DROP INDEX IF EXISTS attendance_justifications_one_pending;
            ALTER TABLE work_sessions DROP COLUMN IF EXISTS public_id;
            ALTER TABLE attendance_adjustments DROP COLUMN IF EXISTS public_id;
            ALTER TABLE attendance_justifications DROP COLUMN IF EXISTS public_id;
            ALTER TABLE attendance_anomalies DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
