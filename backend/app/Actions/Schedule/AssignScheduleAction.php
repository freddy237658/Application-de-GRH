<?php

namespace App\Actions\Schedule;

use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\WorkSchedule;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affecte un horaire à des employés à partir d'une date.
 * L'affectation en cours est clôturée la veille ; l'historique est conservé.
 */
class AssignScheduleAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, EmployeeScheduleAssignment>
     */
    public function execute(WorkSchedule $schedule, Collection $employees, CarbonImmutable $from, ?CarbonImmutable $to, ?int $assignedBy): Collection
    {
        try {
            return DB::transaction(function () use ($schedule, $employees, $from, $to, $assignedBy) {
                return $employees->map(function (Employee $employee) use ($schedule, $from, $to, $assignedBy) {
                    $later = EmployeeScheduleAssignment::query()
                        ->where('employee_id', $employee->id)
                        ->where('effective_from', '>=', $from->toDateString())
                        ->lockForUpdate()
                        ->exists();
                    if ($later) {
                        throw ValidationException::withMessages([
                            'effective_from' => "{$employee->fullName()} a déjà une affectation qui commence à cette date ou après.",
                        ]);
                    }

                    $current = EmployeeScheduleAssignment::query()
                        ->where('employee_id', $employee->id)
                        ->where('effective_from', '<', $from->toDateString())
                        ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))
                        ->lockForUpdate()
                        ->first();
                    if ($current) {
                        $current->update(['effective_to' => $from->subDay()->toDateString()]);
                    }

                    $assignment = EmployeeScheduleAssignment::create([
                        'employee_id' => $employee->id,
                        'work_schedule_id' => $schedule->id,
                        'effective_from' => $from->toDateString(),
                        'effective_to' => $to?->toDateString(),
                        'assigned_by' => $assignedBy,
                    ]);

                    $this->audit->log('schedule.assigned', $employee, before: $current ? [
                        'schedule_id' => $current->work_schedule_id,
                        'effective_to' => $from->subDay()->toDateString(),
                    ] : null, after: [
                        'schedule' => $schedule->name,
                        'effective_from' => $from->toDateString(),
                        'effective_to' => $to?->toDateString(),
                    ]);

                    return $assignment->load('schedule');
                });
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') { // contrainte EXCLUDE : chevauchement
                throw ValidationException::withMessages(['effective_from' => 'Cette période chevauche une autre affectation.']);
            }
            throw $e;
        }
    }
}
