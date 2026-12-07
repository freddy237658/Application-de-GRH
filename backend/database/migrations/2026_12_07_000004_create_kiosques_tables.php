<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domaine 4 — Kiosques et synchronisation
 * Le SQL vient de database/sql/04_kiosques.sql, issu du schéma de référence validé
 * (docs/conception) : contraintes PostgreSQL (clés étrangères composites,
 * index partiels, EXCLUDE, CHECK, triggers) que le Schema Builder ne couvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/04_kiosques.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS failed_attempts CASCADE');
        DB::statement('DROP TABLE IF EXISTS device_sync_batches CASCADE');
        DB::statement('DROP TABLE IF EXISTS device_pairing_codes CASCADE');
        DB::statement('DROP TABLE IF EXISTS devices CASCADE');
    }
};
