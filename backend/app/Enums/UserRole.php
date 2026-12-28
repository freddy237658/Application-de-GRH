<?php

namespace App\Enums;

enum UserRole: string
{
    case OrgAdmin = 'org_admin';
    case Hr = 'hr';
    case PlatformOperator = 'platform_operator';

    public function label(): string
    {
        return match ($this) {
            self::OrgAdmin => 'Administrateur',
            self::Hr => 'RH',
            self::PlatformOperator => 'Superadministrateur INNOVTECH',
        };
    }
}
