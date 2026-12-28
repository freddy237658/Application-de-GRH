<?php

namespace App\Http\Resources;

use App\Models\EmployeeBadge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmployeeBadge */
class BadgeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'badge_number' => $this->badge_number,
            'status' => $this->effectiveStatus()->value,
            'status_label' => $this->effectiveStatus()->label(),
            'issued_at' => $this->issued_at->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'revocation_reason' => $this->revocation_reason,
            'printed_at' => $this->printed_at?->toIso8601String(),
            'print_count' => $this->print_count,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->public_id,
                'full_name' => $this->employee->fullName(),
                'employee_number' => $this->employee->employee_number,
                'status' => $this->employee->status->value,
            ]),
        ];
    }
}
