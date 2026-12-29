<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de l'organisation ; les valeurs par défaut sont posées par la base.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $late_tolerance_minutes
 * @property int $early_leave_tolerance_minutes
 * @property bool $early_leave_enabled
 * @property bool $photo_required
 * @property string $photo_missing_policy
 * @property int $photo_retention_days
 * @property bool $gps_enabled
 * @property bool $pin_fallback_enabled
 * @property string $geofence_policy
 * @property string $express_mode
 * @property list<string> $express_windows
 * @property int|null $badge_validity_days
 * @property int $offline_queue_limit
 * @property int $offline_queue_warning
 * @property int $registry_ttl_hours
 * @property int $clock_skew_threshold_seconds
 * @property int $open_session_alert_hours
 * @property string $break_on_departure_policy
 * @property bool $sound_enabled
 * @property array<string, mixed> $extra
 */
class OrganizationSettings extends Model
{
    use BelongsToOrganization;

    protected $table = 'organization_settings';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'early_leave_enabled' => 'boolean',
            'photo_required' => 'boolean',
            'gps_enabled' => 'boolean',
            'pin_fallback_enabled' => 'boolean',
            'sound_enabled' => 'boolean',
            'extra' => 'array',
            'express_windows' => 'array',
        ];
    }
}
