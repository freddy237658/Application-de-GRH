<?php

namespace App\Services\Schedule;

use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\OrganizationSettings;
use App\Models\WorkScheduleDay;
use Carbon\CarbonImmutable;

/**
 * Détermine l'horaire attendu d'un employé pour une date de service donnée,
 * selon l'affectation en vigueur ce jour-là (jamais l'affectation actuelle).
 */
class ScheduleResolver
{
    /**
     * @param  string  $serviceDate  date de service au format Y-m-d
     * @param  string  $timezone  fuseau de l'organisation
     * @return ExpectedSchedule|null null si l'employé ne travaille pas ce jour-là
     */
    public function for(Employee $employee, string $serviceDate, string $timezone, ?OrganizationSettings $settings = null): ?ExpectedSchedule
    {
        $assignment = EmployeeScheduleAssignment::query()
            ->with('schedule.days.breaks')
            ->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $serviceDate)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $serviceDate))
            ->first();

        if (! $assignment) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $serviceDate, $timezone)->startOfDay();
        /** @var WorkScheduleDay|null $day */
        $day = $assignment->schedule->days->firstWhere('weekday', $date->isoWeekday());
        if (! $day) {
            return null;
        }

        $start = $date->setTimeFromTimeString($day->start_time);
        $end = $date->setTimeFromTimeString($day->end_time);
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay(); // horaire de nuit : fin le lendemain
        }

        return new ExpectedSchedule(
            schedule: $assignment->schedule,
            start: $start->utc(),
            end: $end->utc(),
            lateToleranceMinutes: $day->late_tolerance_minutes ?? $settings->late_tolerance_minutes ?? 10,
            earlyLeaveToleranceMinutes: $day->early_leave_tolerance_minutes ?? $settings->early_leave_tolerance_minutes ?? 10,
        );
    }
}
