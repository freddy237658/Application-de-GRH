<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 10 — Espace plateforme INNOVTECH.
 * Le SQL vient de database/sql/10_plateforme.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/10_plateforme.sql')));
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS organizations_status;
            ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_suspension_check;
            ALTER TABLE organizations DROP COLUMN IF EXISTS suspension_reason, DROP COLUMN IF EXISTS suspended_at,
                DROP COLUMN IF EXISTS contact_phone, DROP COLUMN IF EXISTS city;
        SQL);
    }
};
