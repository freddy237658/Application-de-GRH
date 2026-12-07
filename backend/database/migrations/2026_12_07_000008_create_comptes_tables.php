<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 8 — Cycle de vie des comptes (invitation, vérification d'e-mail).
 * Le SQL vient de database/sql/08_comptes.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/08_comptes.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS user_tokens');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_invited_by_fk');
        DB::statement("UPDATE users SET status = 'disabled' WHERE status = 'invited'");
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active','disabled'))");
        DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS email_verified_at, DROP COLUMN IF EXISTS invited_at, DROP COLUMN IF EXISTS invited_by_id, DROP COLUMN IF EXISTS password_changed_at');
    }
};
