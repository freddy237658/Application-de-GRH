<?php

namespace Database\Seeders;

use App\Actions\Organization\ProvisionOrganizationAction;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration pour le développement local uniquement.
 * Connexion : admin@demo.innovpointage.local / Demo2026!pointage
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
