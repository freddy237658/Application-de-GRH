<?php

namespace App\Actions\Users;

use App\Enums\TokenPurpose;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Un administrateur invite un compte RH ou administrateur de son organisation,
 * ou un opérateur INNOVTECH invite l'administrateur d'une organisation cliente.
 * Le compte reste « invité » (connexion impossible) jusqu'à ce que la personne choisisse son mot de passe.
 */
class InviteUserAction
{
    public function __construct(
        private readonly UserTokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(User $inviter, string $name, string $email, UserRole $role): User
    {
        return $this->into((int) $inviter->organization_id, $inviter, $name, $email, $role);
    }

    public function into(int $organizationId, User $inviter, string $name, string $email, UserRole $role): User
    {
        $user = DB::transaction(function () use ($organizationId, $inviter, $name, $email, $role) {
            $user = new User([
                'organization_id' => $organizationId,
                'name' => $name,
                'email' => mb_strtolower($email),
                // Mot de passe aléatoire jamais communiqué : remplacé à l'activation.
                'password' => Str::random(64),
                'role' => $role,
                'status' => UserStatus::Invited,
            ]);
            $user->invited_at = now();
            // La clé étrangère (organization_id, invited_by_id) n'admet qu'un membre de l'organisation :
            // l'opérateur INNOVTECH qui invite reste tracé dans le journal d'audit.
            $user->invited_by_id = $inviter->organization_id === $organizationId ? $inviter->id : null;
            $user->save();

            $this->audit->log('user.invited', $user, after: ['email' => $user->email, 'role' => $role->value], actor: $inviter, organizationId: $organizationId);

            return $user;
        });

        $this->send($inviter, $user);

        return $user->refresh();
    }

    /** Envoie (ou renvoie) le lien d'activation ; l'ancien lien cesse de fonctionner. */
    public function send(User $inviter, User $user): void
    {
        $token = $this->tokens->issue($user, TokenPurpose::Invitation);
        $user->notify(new UserInvitation(
            $token,
            (string) $user->organization?->name,
            $inviter->isPlatformOperator() ? $inviter->name.' (INNOVTECH)' : $inviter->name,
            TokenPurpose::Invitation->ttlHours(),
        ));
    }
}
