<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Motif de retard ou de départ anticipé, enregistré par les RH après le pointage (cahier §6.1).
 * Le retard factuel reste visible même si le motif est accepté.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $attendance_log_id
 * @property string $kind
 * @property string $reason
 * @property string $channel
 * @property string $status
 * @property int $recorded_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_note
 * @property Carbon|null $created_at
 * @property-read AttendanceLog $log
 * @property-read User $recorder
 * @property-read User|null $reviewer
 */
class AttendanceJustification extends Model
{
    use BelongsToOrganization, HasPublicId;

    public const KINDS = ['late' => 'Retard', 'early_leave' => 'Départ anticipé', 'other' => 'Autre'];

    public const CHANNELS = ['oral' => 'Oral', 'written' => 'Écrit', 'email' => 'E-mail', 'other' => 'Autre'];

    public const STATUSES = ['pending' => 'En attente', 'justified' => 'Justifié', 'rejected' => 'Rejeté'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<AttendanceLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(AttendanceLog::class, 'attendance_log_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
