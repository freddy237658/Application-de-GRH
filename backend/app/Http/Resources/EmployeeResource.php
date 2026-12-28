<?php

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Employee */
class EmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'employee_number' => $this->employee_number,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->public_id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ] : null),
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'hire_date' => $this->hire_date?->toDateString(),
            'status' => $this->status->value,
            'deactivated_at' => $this->deactivated_at?->toIso8601String(),
            // Code PIN de secours : seulement son état, jamais le code ni son empreinte.
            'pin' => [
                'set' => $this->pin_hash !== null,
                'set_at' => $this->pin_set_at?->toIso8601String(),
                'locked_until' => $this->pin_locked_until?->isFuture() ? $this->pin_locked_until->toIso8601String() : null,
            ],
            'schedule_assignments' => ScheduleAssignmentResource::collection($this->whenLoaded('scheduleAssignments')),
        ];
    }
}
