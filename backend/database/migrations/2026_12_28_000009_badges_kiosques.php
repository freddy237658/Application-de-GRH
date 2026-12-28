<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 9 — Compléments badges et kiosques (lot L2).
 * Le SQL vient de database/sql/09_badges_kiosques.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/09_badges_kiosques.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS device_pairing_codes_one_pending;
            DROP INDEX IF EXISTS devices_org_status;
            ALTER TABLE devices DROP CONSTRAINT IF EXISTS devices_revoked_token_check;
            ALTER TABLE devices DROP COLUMN IF EXISTS created_by;
            ALTER TABLE employee_badges DROP CONSTRAINT IF EXISTS employee_badges_revoked_check;
            DROP INDEX IF EXISTS employee_badges_org_status;
            DROP INDEX IF EXISTS employee_badges_public_id;
            ALTER TABLE employee_badges DROP COLUMN IF EXISTS print_count, DROP COLUMN IF EXISTS issued_by, DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
