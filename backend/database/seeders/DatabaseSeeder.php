<?php

namespace Database\Seeders;

use App\Actions\Organization\ProvisionOrganizationAction;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration pour le développement local uniquement.
 * Organisation : admin@demo.innovpointage.local / Demo2026!pointage (sur /login)
 * Superadministrateur INNOVTECH : superadmin@innovtech.local / Demo2026!pointage (sur /innovtech/connexion)
 */
class DatabaseSeeder extends Seeder
{
    public function run(ProvisionOrganizationAction $provision): void
    {
        $result = $provision->execute(
            name: 'INNOVTECH Démo',
            adminName: 'Admin Démo',
            adminEmail: 'admin@demo.innovpointage.local',
            adminPassword: 'Demo2026!pointage',
            slug: 'innovtech-demo',
        );

        $hr = new User([
            'organization_id' => $result['organization']->id,
            'name' => 'RH Démo',
            'email' => 'rh@demo.innovpointage.local',
            'password' => 'Demo2026!pointage',
            'role' => UserRole::Hr,
        ]);
        $hr->email_verified_at = now();
        $hr->save();

        $operator = new User([
            'organization_id' => null,
            'name' => 'Équipe INNOVTECH',
            'email' => 'superadmin@innovtech.local',
            'password' => 'Demo2026!pointage',
            'role' => UserRole::PlatformOperator,
        ]);
        $operator->email_verified_at = now();
        $operator->save();

        // Seconde organisation, pour vérifier l'isolation à la main.
        $provision->execute(
            name: 'Organisation Test B',
            adminName: 'Admin B',
            adminEmail: 'admin@b.innovpointage.local',
            adminPassword: 'Demo2026!pointage',
            slug: 'organisation-b',
        );
    }
}
