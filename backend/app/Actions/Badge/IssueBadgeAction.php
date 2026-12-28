<?php

namespace App\Actions\Badge;

use App\Enums\BadgeStatus;
use App\Enums\RecordStatus;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\OrganizationSettings;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Badge\BadgeTokenService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Émet le badge d'un employé, ou le renouvelle : l'ancien passe « remplacé » et cesse aussitôt de fonctionner.
 * Un seul badge actif par employé (index unique partiel en base).
 */
class IssueBadgeAction
{
    public function __construct(
        private readonly BadgeTokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(Employee $employee, User $actor, bool $renew = false): EmployeeBadge
    {
        if ($employee->status !== RecordStatus::Active) {
            throw ValidationException::withMessages(['employee' => 'Impossible d\'émettre un badge pour un employé désactivé.']);
        }

        return DB::transaction(function () use ($employee, $actor, $renew) {
            // Sérialise les émissions de l'organisation : numéro de badge séquentiel et un seul actif.
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [42, $employee->organization_id]);

            $current = EmployeeBadge::query()->where('employee_id', $employee->id)
                ->where('status', BadgeStatus::Active)->lockForUpdate()->first();

            if ($current && ! $renew) {
                throw ValidationException::withMessages(['employee' => 'Cet employé a déjà un badge actif. Utilisez « Renouveler ».']);
            }
            if ($current) {
                $current->forceFill(['status' => BadgeStatus::Replaced])->save();
            }

            $badge = new EmployeeBadge([
                'employee_id' => $employee->id,
                'badge_number' => $this->nextNumber($employee->organization_id),
                'issued_at' => now(),
                'expires_at' => $this->expiry($employee->organization_id),
                'issued_by' => $actor->id,
            ]);
            $badge->organization_id = $employee->organization_id;
            $badge->public_id = (string) Str::uuid();
            $badge->token_hash = $this->tokens->hash($this->tokens->tokenFor($badge));
            $badge->save();

            $this->audit->log($current ? 'badge.renewed' : 'badge.issued', $badge, before: $current ? [
                'badge_number' => $current->badge_number,
            ] : null, after: [
                'badge_number' => $badge->badge_number,
                'employee' => $employee->employee_number,
                'expires_at' => $badge->expires_at?->toIso8601String(),
            ], actor: $actor);

            return $badge->refresh();
        });
    }

    private function nextNumber(int $organizationId): string
    {
        $max = EmployeeBadge::withoutGlobalScopes()->where('organization_id', $organizationId)
            ->max(DB::raw("NULLIF(regexp_replace(badge_number, '\\D', '', 'g'), '')::bigint"));

        return 'B'.str_pad((string) (((int) $max) + 1), 6, '0', STR_PAD_LEFT);
    }

    private function expiry(int $organizationId): ?Carbon
    {
        $days = OrganizationSettings::withoutGlobalScopes()->where('organization_id', $organizationId)->value('badge_validity_days');

        return $days ? now()->addDays((int) $days)->endOfDay() : null;
    }
}
