<?php

namespace App\Models;

use App\Enums\SessionState;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Session de travail : arrivée, pauses et départ d'un employé pour une date de service.
 * Les valeurs calculées (retard, net…) sont dérivées des événements bruts (attendance_logs).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $employee_id
 * @property Carbon $service_date
 * @property int|null $work_schedule_id
 * @property Carbon|null $expected_start
 * @property Carbon|null $expected_end
 * @property SessionState $state
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property int $late_minutes
 * @property int $late_over_tolerance_minutes
 * @property int|null $early_leave_minutes
 * @property int|null $break_minutes
 * @property int|null $net_minutes
 * @property bool $is_complete
 * @property bool $is_off_schedule
 * @property-read Employee $employee
 */
class WorkSession extends Model
{
    use BelongsToOrganization, HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'expected_start' => 'datetime',
            'expected_end' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'state' => SessionState::class,
            'is_complete' => 'boolean',
            'is_off_schedule' => 'boolean',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<AttendanceLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class)->orderBy('occurred_at')->orderBy('id');
    }
}
