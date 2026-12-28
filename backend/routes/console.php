<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tâches planifiées (étude d'architecture, section « Tâches planifiées »).
Schedule::command('innov:badges:expire')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('innov:attendance:detect-open')->hourly()->withoutOverlapping();
