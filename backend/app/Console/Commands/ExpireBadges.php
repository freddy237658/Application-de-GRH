<?php

namespace App\Console\Commands;

use App\Enums\BadgeStatus;
use App\Models\EmployeeBadge;
use Illuminate\Console\Command;

/** Passe en « expiré » les badges actifs dont la date de validité est dépassée (chaque nuit). */
class ExpireBadges extends Command
{
    protected $signature = 'innov:badges:expire';

    protected $description = 'Marque comme expirés les badges dont la date de validité est passée';

    public function handle(): int
    {
        $count = EmployeeBadge::withoutGlobalScopes()
            ->where('status', BadgeStatus::Active)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => BadgeStatus::Expired, 'updated_at' => now()]);

        $this->info("{$count} badge(s) expiré(s).");

        return self::SUCCESS;
    }
}
