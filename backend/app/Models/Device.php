<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kiosque (tablette) d'une organisation. Identité distincte des comptes admin et des badges.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $name
 * @property string|null $location_label
 * @property string|null $token_hash
 * @property DeviceStatus $status
 * @property string|null $app_version
 * @property Carbon|null $last_seen_at
 * @property int|null $last_known_queue_size
 * @property int|null $last_clock_skew_seconds
 * @property string|null $zone_latitude
 * @property string|null $zone_longitude
 * @property int|null $zone_radius_m
 * @property string|null $last_latitude
 * @property string|null $last_longitude
 * @property string|null $last_gps_accuracy_m
 * @property Carbon|null $last_gps_at
 * @property Carbon|null $paired_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 */
class Device extends Model
{
    use BelongsToOrganization, HasPublicId;

    /** Sans heartbeat depuis ce délai, le kiosque est affiché hors ligne. */
    public const OFFLINE_AFTER_MINUTES = 10;

    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['name', 'location_label'];

    protected $hidden = ['id', 'organization_id', 'token_hash', 'revoked_by', 'created_by'];

    protected function casts(): array
    {
        return [
            'status' => DeviceStatus::class,
            'last_seen_at' => 'datetime',
            'paired_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_gps_at' => 'datetime',
            'zone_radius_m' => 'integer',
        ];
    }

    public function hasZone(): bool
    {
        return $this->zone_latitude !== null && $this->zone_longitude !== null && $this->zone_radius_m !== null;
    }

    public function isOnline(): bool
    {
        return $this->status === DeviceStatus::Active
            && $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES));
    }
}
