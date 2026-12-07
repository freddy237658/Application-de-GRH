<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 3 — Horaires
 * Le SQL vient de database/sql/03_horaires.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/03_horaires.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS employee_schedule_assignments CASCADE');
        DB::statement('DROP TABLE IF EXISTS work_schedule_breaks CASCADE');
        DB::statement('DROP TABLE IF EXISTS work_schedule_days CASCADE');
        DB::statement('DROP TABLE IF EXISTS work_schedules CASCADE');
    }
};
