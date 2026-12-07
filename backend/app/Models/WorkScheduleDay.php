<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $weekday 1 = lundi … 7 = dimanche (ISO)
 * @property string $start_time
 * @property string $end_time
 * @property int|null $late_tolerance_minutes
 * @property int|null $early_leave_tolerance_minutes
 * @property-read Collection<int, WorkScheduleBreak> $breaks
 */
class WorkScheduleDay extends Model
{
    protected $fillable = ['weekday', 'start_time', 'end_time', 'late_tolerance_minutes', 'early_leave_tolerance_minutes'];

    /** @return BelongsTo<WorkSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    /** @return HasMany<WorkScheduleBreak, $this> */
    public function breaks(): HasMany
    {
        return $this->hasMany(WorkScheduleBreak::class)->orderBy('start_time');
    }
}
