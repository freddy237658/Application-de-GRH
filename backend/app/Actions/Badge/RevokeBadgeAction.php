<?php

namespace App\Actions\Badge;

use App\Enums\BadgeStatus;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/** Révoque un badge (perte, vol, départ). Les kiosques hors ligne l'apprennent à la synchronisation suivante. */
class RevokeBadgeAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(EmployeeBadge $badge, User $actor, string $reason): EmployeeBadge
    {
        if ($badge->status !== BadgeStatus::Active) {
            throw ValidationException::withMessages(['badge' => 'Seul un badge actif peut être révoqué.']);
        }

        $badge->forceFill([
            'status' => BadgeStatus::Revoked,
            'revoked_at' => now(),
            'revoked_by' => $actor->id,
            'revocation_reason' => $reason,
        ])->save();

        $this->audit->log('badge.revoked', $badge, before: ['status' => 'active'], after: [
            'status' => 'revoked',
            'badge_number' => $badge->badge_number,
            'reason' => $reason,
        ], actor: $actor);

        return $badge;
    }
}
