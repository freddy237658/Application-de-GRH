<?php

namespace App\Models;

use App\Enums\AttendanceEventType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Événement brut de pointage. Immuable (déclencheur en base) : on ne fait qu'insérer.
 *
 * @property int $id
 * @property string $event_uuid
 * @property int $organization_id
 * @property int $employee_id
 * @property int $badge_id
 * @property int $device_id
 * @property int|null $work_session_id
 * @property AttendanceEventType $event_type
 * @property string $selection_mode
 * @property Carbon $occurred_at
 * @property Carbon $received_at
 * @property int $device_sequence
 * @property bool $was_offline
 * @property bool $registry_stale
 * @property int|null $clock_skew_seconds
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $gps_accuracy_m
 * @property string $capture_status
 * @property string $processing_status
 * @property string|null $rejection_reason
 * @property string $identification_method
 * @property string|null $zone_status
 * @property int|null $zone_distance_m
 * @property int|null $sync_batch_id
 * @property-read Employee $employee
 * @property-read Device $device
 * @property-read WorkSession|null $workSession
 * @property-read AttendancePhoto|null $photo
 */
class AttendanceLog extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event_type' => AttendanceEventType::class,
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'gps_captured_at' => 'datetime',
            'was_offline' => 'boolean',
            'registry_stale' => 'boolean',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }

    /** @return HasOne<AttendancePhoto, $this> */
    public function photo(): HasOne
    {
        return $this->hasOne(AttendancePhoto::class);
    }

    /** @return HasMany<AttendanceJustification, $this> */
    public function justifications(): HasMany
    {
        return $this->hasMany(AttendanceJustification::class)->orderByDesc('id');
    }
}
