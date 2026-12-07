<?php

namespace App\Models;

use App\Enums\TokenPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jeton à usage unique envoyé par e-mail (invitation, vérification d'adresse).
 * Lu avant toute connexion : pas de scope d'organisation, la recherche se fait par empreinte.
 *
 * @property int $id
 * @property int|null $organization_id
 * @property int $user_id
 * @property TokenPurpose $purpose
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property-read User $user
 */
class UserToken extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['organization_id', 'user_id', 'purpose', 'token_hash', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return [
            'purpose' => TokenPurpose::class,
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }
}
