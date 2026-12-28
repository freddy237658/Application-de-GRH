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
    public function execute(string $name, string $adminName, string $adminEmail, string $adminPassword, ?string $slug = null, bool $emailVerified = true, string $source = 'innovtech'): array
    {
        return DB::transaction(function () use ($name, $adminName, $adminEmail, $adminPassword, $slug, $emailVerified, $source) {
            $organization = $this->createOrganization($name, $slug);

            $admin = new User([
                'organization_id' => $organization->id,
                'name' => $adminName,
                'email' => mb_strtolower($adminEmail),
                'password' => $adminPassword,
                'role' => UserRole::OrgAdmin,
            ]);
            // Une adresse saisie par INNOVTECH est considérée comme vérifiée.
            $admin->email_verified_at = $emailVerified ? now() : null;
            $admin->password_changed_at = now();
            $admin->save();

            $this->audit->log('organization.provisioned', $organization, after: [
                'name' => $organization->name,
                'slug' => $organization->slug,
                'admin_email' => $admin->email,
                'source' => $source,
            ], organizationId: $organization->id);

            return ['organization' => $organization->refresh(), 'admin' => $admin->refresh()];
        });
    }

    /** Organisation et paramètres par défaut, sans compte (à appeler dans une transaction). */
    public function createOrganization(string $name, ?string $slug = null, ?string $timezone = null): Organization
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => $slug ?: $this->uniqueSlug($name),
            'timezone' => $timezone ?? config('app.organization_default_timezone', 'Africa/Douala'),
            'locale' => 'fr',
        ]);

        $settings = new OrganizationSettings;
        $settings->organization_id = $organization->id;
        $settings->save();

        return $organization;
    }

    public function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'organisation', 70, '');
        $slug = $base;
        for ($i = 2; Organization::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
