<?php

namespace App\Services\Auth;

use App\Enums\TokenPurpose;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Émet et consomme les jetons envoyés par e-mail.
 * Le jeton en clair n'existe que dans le lien ; la base ne garde que son empreinte SHA-256.
 */
class UserTokenService
{
    /** Émet un nouveau jeton et invalide les précédents du même usage. */
    public function issue(User $user, TokenPurpose $purpose): string
    {
        $this->revoke($user, $purpose);

        $plain = Str::random(64);
        UserToken::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addHours($purpose->ttlHours()),
        ]);

        return $plain;
    }

    /** Jeton valide (non utilisé, non expiré), sans le consommer. */
    public function find(string $plain, TokenPurpose $purpose): ?UserToken
    {
        return UserToken::query()
            ->where('token_hash', hash('sha256', $plain))
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Consomme le jeton et exécute $then dans la même transaction.
     *
     * @template T
     *
     * @param  callable(User): T  $then
     * @return T|null null si le jeton est invalide, expiré ou déjà utilisé
     */
    public function consume(string $plain, TokenPurpose $purpose, callable $then): mixed
    {
        return DB::transaction(function () use ($plain, $purpose, $then) {
            $token = UserToken::query()
                ->where('token_hash', hash('sha256', $plain))
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $token) {
                return null;
            }

            $token->forceFill(['used_at' => now()])->save();

            return $then($token->user);
        });
    }

    public function revoke(User $user, TokenPurpose $purpose): void
    {
        UserToken::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('used_at')->update(['used_at' => now()]);
    }
}
