<?php

namespace App\Services\Schedule;

use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;

/** Horaire attendu d'un employé pour une date de service, en instants UTC. */
final readonly class ExpectedSchedule
{
    public function __construct(
        public WorkSchedule $schedule,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public int $lateToleranceMinutes,
        public int $earlyLeaveToleranceMinutes,
    ) {}
}
