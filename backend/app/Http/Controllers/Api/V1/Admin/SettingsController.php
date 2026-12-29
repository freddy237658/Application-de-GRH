<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\OrganizationSettings;
use App\Services\Audit\AuditLogger;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    private const FIELDS = [
        'late_tolerance_minutes', 'early_leave_tolerance_minutes', 'early_leave_enabled', 'photo_required',
        'photo_missing_policy', 'photo_retention_days', 'gps_enabled', 'badge_validity_days',
        'open_session_alert_hours', 'break_on_departure_policy', 'sound_enabled',
        'offline_queue_limit', 'offline_queue_warning', 'registry_ttl_hours', 'clock_skew_threshold_seconds', 'pin_fallback_enabled', 'geofence_policy', 'express_mode', 'express_windows',
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly CurrentOrganization $current) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $organization = $this->current->get();
        /** @var OrganizationSettings $settings */
        $settings = $organization->settings;
        $before = $this->payload();

        $organization->update($request->safe()->only(['name', 'timezone']));
        $settings->update($request->safe()->except(['name', 'timezone']));

        $after = $this->payload();
        // Comparaison valeur par valeur (les plages d'heures de pointe sont des listes).
        $changed = array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        $this->audit->log('settings.updated', $settings, before: array_intersect_key($before, array_flip($changed)), after: array_intersect_key($after, array_flip($changed)));

        return response()->json(['data' => $after]);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $organization = $this->current->get()->refresh();

        return ['name' => $organization->name, 'timezone' => $organization->timezone]
            + $organization->settings->only(self::FIELDS);
    }
}
