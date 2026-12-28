<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Organisation vue par l'équipe INNOVTECH : coordonnées, état et volumes.
 * Jamais de donnée RH détaillée (employés, pointages, photos).
 *
 * @mixin Organization
 */
class PlatformOrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'timezone' => $this->timezone,
            'city' => $this->city,
            'contact_phone' => $this->contact_phone,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspension_reason' => $this->suspension_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'employees_count' => $this->whenCounted('employees'),
            'users_count' => $this->whenCounted('users'),
            'devices_count' => $this->whenCounted('devices'),
            'admin' => $this->whenLoaded('users', function () {
                $admin = $this->users->first();

                return $admin ? ['name' => $admin->name, 'email' => $admin->email, 'status' => $admin->status->value] : null;
            }),
        ];
    }
}
