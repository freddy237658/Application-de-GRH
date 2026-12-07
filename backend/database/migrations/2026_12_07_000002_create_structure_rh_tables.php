<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 2 — Structure RH
 * Le SQL vient de database/sql/02_structure_rh.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/02_structure_rh.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS employee_badges CASCADE');
        DB::statement('DROP TABLE IF EXISTS employees CASCADE');
        DB::statement('DROP TABLE IF EXISTS departments CASCADE');
    }
};
