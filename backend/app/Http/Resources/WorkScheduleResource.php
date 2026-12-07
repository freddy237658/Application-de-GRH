<?php

namespace App\Http\Resources;

use App\Models\WorkSchedule;
use App\Models\WorkScheduleBreak;
use App\Models\WorkScheduleDay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkSchedule */
class WorkScheduleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'description' => $this->description,
            'crosses_midnight' => $this->crosses_midnight,
            'status' => $this->status->value,
            'days' => $this->whenLoaded('days', fn () => $this->days->map(fn (WorkScheduleDay $day) => [
                'weekday' => $day->weekday,
                'start_time' => substr($day->start_time, 0, 5),
                'end_time' => substr($day->end_time, 0, 5),
                'late_tolerance_minutes' => $day->late_tolerance_minutes,
                'early_leave_tolerance_minutes' => $day->early_leave_tolerance_minutes,
                'breaks' => $day->breaks->map(fn (WorkScheduleBreak $b) => [
                    'start_time' => substr($b->start_time, 0, 5),
                    'end_time' => substr($b->end_time, 0, 5),
                    'is_paid' => $b->is_paid,
                ])->values(),
            ])->values()),
        ];
    }
}
