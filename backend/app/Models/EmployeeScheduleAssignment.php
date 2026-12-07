<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Affectation datée d'un horaire à un employé. La base interdit les chevauchements.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $work_schedule_id
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property-read WorkSchedule $schedule
 * @property-read Employee $employee
 */
class EmployeeScheduleAssignment extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['employee_id', 'work_schedule_id', 'effective_from', 'effective_to', 'assigned_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date'];
    }

    /** @return BelongsTo<WorkSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
