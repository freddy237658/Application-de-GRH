<?php

namespace App\Actions\Organization;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée une organisation, ses paramètres par défaut et son premier administrateur.
 * Provisionnement manuel par INNOVTECH en v1 (cahier des charges §2.1).
 */
class ProvisionOrganizationAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{organization: Organization, admin: User}
     */
    public function execute(string $name, string $adminName, string $adminEmail, string $adminPassword, ?string $slug = null): array
    {
        return DB::transaction(function () use ($name, $adminName, $adminEmail, $adminPassword, $slug) {
            $organization = Organization::create([
                'name' => $name,
                'slug' => $slug ?? Str::slug($name),
                'timezone' => config('app.organization_default_timezone', 'Africa/Douala'),
                'locale' => 'fr',
            ]);

            $settings = new OrganizationSettings;
            $settings->organization_id = $organization->id;
            $settings->save();

            $admin = User::create([
                'organization_id' => $organization->id,
                'name' => $adminName,
                'email' => mb_strtolower($adminEmail),
                'password' => $adminPassword,
                'role' => UserRole::OrgAdmin,
            ]);

            $this->audit->log('organization.provisioned', $organization, after: [
                'name' => $organization->name,
                'slug' => $organization->slug,
                'admin_email' => $admin->email,
            ], organizationId: $organization->id);

            return ['organization' => $organization->refresh(), 'admin' => $admin->refresh()];
        });
    }
}
