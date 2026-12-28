<?php

namespace App\Http\Resources;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Device */
class DeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'location_label' => $this->location_label,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'online' => $this->isOnline(),
            'app_version' => $this->app_version,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_known_queue_size' => $this->last_known_queue_size,
            'last_clock_skew_seconds' => $this->last_clock_skew_seconds,
            'paired_at' => $this->paired_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
