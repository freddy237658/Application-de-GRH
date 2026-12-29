<?php

namespace App\Http\Resources;

use App\Models\Device;
use App\Models\OrganizationSettings;
use App\Services\Zone\ZoneCheck;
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
            'zone' => $this->hasZone() ? [
                'latitude' => (float) $this->zone_latitude,
                'longitude' => (float) $this->zone_longitude,
                'radius_m' => $this->zone_radius_m,
            ] : null,
            'last_position' => $this->last_latitude !== null ? [
                'latitude' => (float) $this->last_latitude,
                'longitude' => (float) $this->last_longitude,
                'accuracy_m' => $this->last_gps_accuracy_m !== null ? (int) round((float) $this->last_gps_accuracy_m) : null,
                'at' => $this->last_gps_at?->toIso8601String(),
                'zone_status' => $this->zoneStatus(),
            ] : null,
        ];
    }

    /** @return array{status: string, distance: int|null}|null */
    private function zoneStatus(): ?array
    {
        if (! $this->hasZone() || $this->last_latitude === null) {
            return null;
        }
        $settings = (new OrganizationSettings)->forceFill(['gps_enabled' => true, 'geofence_policy' => 'warn']);

        return ZoneCheck::evaluate($this->resource, $settings, (float) $this->last_latitude, (float) $this->last_longitude,
            $this->last_gps_accuracy_m !== null ? (float) $this->last_gps_accuracy_m : null);
    }
}
