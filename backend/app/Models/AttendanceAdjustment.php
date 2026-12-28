<?php

namespace App\Models;

use App\Enums\AttendanceEventType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Régularisation (cahier §6.2) : écriture séparée qui corrige ou complète un pointage.
 * L'événement source et sa valeur initiale restent intacts et consultables.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $employee_id
 * @property int|null $work_session_id
 * @property int|null $source_attendance_log_id
 * @property Carbon $service_date
 * @property AttendanceEventType $event_type
 * @property Carbon|null $original_time
 * @property Carbon $corrected_time
 * @property string $reason
 * @property int $author_id
 * @property string $approval_state
 * @property Carbon|null $created_at
 * @property-read User $author
 */
class AttendanceAdjustment extends Model
{
    use BelongsToOrganization, HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'event_type' => AttendanceEventType::class,
            'original_time' => 'datetime',
            'corrected_time' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
