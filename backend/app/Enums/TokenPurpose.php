<?php

namespace App\Enums;

/** Usage d'un jeton envoyé par e-mail (table user_tokens). */
enum TokenPurpose: string
{
    case Invitation = 'invitation';
    case EmailVerification = 'email_verification';

    public function ttlHours(): int
    {
        return match ($this) {
            self::Invitation => (int) config('innovpointage.invitation_ttl_hours'),
            self::EmailVerification => (int) config('innovpointage.email_verification_ttl_hours'),
        };
    }
}
