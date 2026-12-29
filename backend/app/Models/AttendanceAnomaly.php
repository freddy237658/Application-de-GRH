<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Anomalie à revoir par les RH (photo manquante, départ sans arrivée, hors horaire…).
 * Une correction ne l'efface jamais : elle est résolue ou ignorée avec une note (cahier §6.2).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int|null $employee_id
 * @property int|null $attendance_log_id
 * @property int|null $work_session_id
 * @property int|null $device_id
 * @property string $anomaly_type
 * @property string $severity
 * @property string $status
 * @property array<string, mixed>|null $details
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 * @property Carbon|null $created_at
 * @property-read Employee|null $employee
 * @property-read AttendanceLog|null $log
 * @property-read WorkSession|null $workSession
 * @property-read Device|null $device
 * @property-read User|null $resolver
 */
class AttendanceAnomaly extends Model
{
    use BelongsToOrganization, HasPublicId;

    public const TYPES = [
        'departure_without_arrival' => 'Départ sans arrivée',
        'open_session' => 'Arrivée sans départ',
        'open_break' => 'Pause non clôturée',
        'suspicious_clock' => 'Horloge suspecte',
        'sync_conflict' => 'Conflit de synchronisation',
        'missing_photo' => 'Photo manquante',
        'suspicious_badge' => 'Badge suspect',
        'off_schedule' => 'Hors horaire',
        'invalid_attempts' => 'Tentatives invalides',
        'pin_punch' => 'Pointage par code PIN',
        'out_of_zone' => 'Kiosque hors de sa zone',
        'disputed_on_kiosk' => 'Contesté sur la tablette (« Pas moi »)',
    ];

    public const STATUSES = ['open' => 'À traiter', 'in_progress' => 'En cours', 'resolved' => 'Résolue', 'ignored' => 'Ignorée'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<AttendanceLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(AttendanceLog::class, 'attendance_log_id');
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
