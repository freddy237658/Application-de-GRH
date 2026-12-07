<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 7 — Transverse
 * Le SQL vient de database/sql/07_transverse.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/07_transverse.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS report_exports CASCADE');
        DB::statement('DROP TABLE IF EXISTS photo_archive_items CASCADE');
        DB::statement('DROP TABLE IF EXISTS photo_archives CASCADE');
        DB::statement('DROP TABLE IF EXISTS audit_logs CASCADE');
        DB::statement('DROP TABLE IF EXISTS notifications CASCADE');
    }
};
