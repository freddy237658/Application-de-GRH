<?php

namespace App\Http\Resources;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Department */
class DepartmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'responsible' => $this->whenLoaded('responsible', fn () => $this->responsible ? [
                'id' => $this->responsible->public_id,
                'name' => $this->responsible->name,
            ] : null),
            'employees_count' => $this->whenCounted('employees'),
            'status' => $this->status->value,
        ];
    }
}
