<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 1 — Organisation et accès
 * Le SQL vient de database/sql/01_organisation_acces.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/01_organisation_acces.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS users CASCADE');
        DB::statement('DROP TABLE IF EXISTS organization_settings CASCADE');
        DB::statement('DROP TABLE IF EXISTS organizations CASCADE');
    }
};
