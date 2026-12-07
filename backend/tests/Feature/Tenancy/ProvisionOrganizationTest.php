<?php

namespace Tests\Feature\Tenancy;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProvisionOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_commande_cree_organisation_parametres_et_admin(): void
    {
        $this->artisan('innov:organization:create', [
            'name' => 'Collège Bilingue de Douala',
            'admin-email' => 'Direction@College.cm',
            'admin-name' => 'M. Directeur',
        ])->assertSuccessful();

        $organization = Organization::where('slug', 'college-bilingue-de-douala')->firstOrFail();
        $this->assertSame('Africa/Douala', $organization->timezone);
        $this->assertNotNull($organization->settings);
        $this->assertSame(10, $organization->settings->late_tolerance_minutes);
        $this->assertSame(90, $organization->settings->photo_retention_days);

        $admin = User::withoutGlobalScopes()->where('email', 'direction@college.cm')->firstOrFail();
        $this->assertSame($organization->id, $admin->organization_id);
        $this->assertSame('org_admin', $admin->role->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.provisioned', 'organization_id' => $organization->id]);
    }
}
