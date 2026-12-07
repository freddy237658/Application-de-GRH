<?php

namespace App\Http\Resources;

use App\Models\EmployeeScheduleAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmployeeScheduleAssignment */
class ScheduleAssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'schedule' => ['id' => $this->schedule->public_id, 'name' => $this->schedule->name],
            'effective_from' => $this->effective_from->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
        ];
    }
}
