<?php

namespace App\Enums;

enum BadgeStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Revoked => 'Révoqué',
            self::Expired => 'Expiré',
            self::Replaced => 'Remplacé',
        };
    }
}
