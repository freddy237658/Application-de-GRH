<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Écrit dans le journal d'audit. Ne jamais y passer de mot de passe, jeton ou secret.
 */
class AuditLogger
{
    /** Champs retirés systématiquement des valeurs avant/après. */
    private const SECRET_KEYS = ['password', 'remember_token', 'token', 'token_hash', 'code_hash'];

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly Request $request,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  array<string, mixed>  $context
     */
    public function log(
        string $action,
        ?Model $entity = null,
        ?array $before = null,
        ?array $after = null,
        array $context = [],
        ?User $actor = null,
        ?int $organizationId = null,
    ): AuditLog {
        $actor ??= $this->request->user();

        return AuditLog::create([
            'organization_id' => $organizationId ?? $this->organization->id() ?? $actor?->organization_id,
            'actor_type' => $actor ? ($actor->isPlatformOperator() ? 'operator' : 'user') : 'system',
            'actor_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'before' => $this->clean($before),
            'after' => $this->clean($after),
            'ip_address' => $this->request->ip(),
            'user_agent' => substr((string) $this->request->userAgent(), 0, 255) ?: null,
            'context' => $context ?: null,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function clean(?array $values): ?array
    {
        return $values === null ? null : array_diff_key($values, array_flip(self::SECRET_KEYS));
    }
}
