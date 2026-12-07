<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 6 — Suivi RH
 * Le SQL vient de database/sql/06_suivi_rh.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/06_suivi_rh.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS attendance_adjustments CASCADE');
        DB::statement('DROP TABLE IF EXISTS attendance_reviews CASCADE');
        DB::statement('DROP TABLE IF EXISTS attendance_justifications CASCADE');
        DB::statement('DROP TABLE IF EXISTS attendance_anomalies CASCADE');
    }
};
