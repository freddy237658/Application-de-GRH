<?php

namespace App\Enums;

enum DeviceStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente de jumelage',
            self::Active => 'Jumelé',
            self::Revoked => 'Révoqué',
        };
    }
}
