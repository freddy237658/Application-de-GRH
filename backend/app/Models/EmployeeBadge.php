<?php

namespace App\Models;

use App\Enums\BadgeStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Badge QR d'un employé. La base ne garde que l'empreinte SHA-256 du jeton.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $employee_id
 * @property string $badge_number
 * @property string $token_hash
 * @property BadgeStatus $status
 * @property Carbon $issued_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $updated_at
 * @property int|null $revoked_by
 * @property string|null $revocation_reason
 * @property Carbon|null $printed_at
 * @property int $print_count
 * @property int|null $issued_by
 * @property-read Employee $employee
 */
class EmployeeBadge extends Model
{
    use BelongsToOrganization, HasPublicId;

    protected $attributes = ['status' => 'active', 'print_count' => 0];

    protected $fillable = ['employee_id', 'badge_number', 'token_hash', 'status', 'issued_at', 'expires_at', 'issued_by'];

    protected $hidden = ['id', 'organization_id', 'employee_id', 'token_hash', 'revoked_by', 'issued_by'];

    protected function casts(): array
    {
        return [
            'status' => BadgeStatus::class,
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Statut affiché : un badge actif dont la date est passée est « expiré » avant même la tâche de nuit. */
    public function effectiveStatus(): BadgeStatus
    {
        return $this->status === BadgeStatus::Active && $this->expires_at !== null && ! $this->expires_at->isFuture()
            ? BadgeStatus::Expired
            : $this->status;
    }

    public function isUsable(): bool
    {
        return $this->status === BadgeStatus::Active && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
