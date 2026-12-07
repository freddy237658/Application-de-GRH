<?php

namespace Tests\Feature\Tenancy;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Scénarios d'acceptation §14.1 : visibilité limitée à son organisation,
 * identifiant d'une autre organisation refusé même en modifiant l'URL.
 */
class OrganizationIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_ne_voit_que_les_comptes_de_son_organisation(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $adminA = User::factory()->for($orgA)->create();
        User::factory()->for($orgA)->hr()->create();
        User::factory()->for($orgB)->count(3)->create();

        $response = $this->actingAs($adminA)->getJson('/api/v1/admin/users')->assertOk();

        $this->assertCount(2, $response->json('data'));
    }

    public function test_un_identifiant_d_une_autre_organisation_renvoie_404(): void
    {
        $adminA = User::factory()->create();
        $userB = User::factory()->create();

        $this->actingAs($adminA)->getJson("/api/v1/admin/users/{$userB->public_id}")->assertNotFound();
        $this->actingAs($adminA)->getJson("/api/v1/admin/users/{$adminA->public_id}")->assertOk();
    }

    public function test_l_identifiant_interne_n_est_pas_accepte_dans_l_url(): void
    {
        $adminA = User::factory()->create();

        $this->actingAs($adminA)->getJson("/api/v1/admin/users/{$adminA->id}")->assertNotFound();
    }

    public function test_l_organisation_courante_vient_du_compte(): void
    {
        $adminA = User::factory()->create();

        $this->actingAs($adminA)->getJson('/api/v1/admin/organization')
            ->assertOk()
            ->assertJsonPath('data.id', $adminA->organization->public_id);
    }

    public function test_espace_admin_refuse_sans_connexion_compte_desactive_ou_operateur(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        $this->actingAs(User::factory()->disabled()->create())->getJson('/api/v1/admin/users')->assertForbidden();
        $this->actingAs(User::factory()->platformOperator()->create())->getJson('/api/v1/admin/users')
            ->assertForbidden()->assertJsonPath('code', 'organization_required');
    }

    public function test_organisation_suspendue_bloquee(): void
    {
        $user = User::factory()->for(Organization::factory()->suspended())->create();

        $this->actingAs($user)->getJson('/api/v1/admin/users')->assertForbidden()->assertJsonPath('code', 'organization_suspended');
    }

    public function test_la_base_refuse_un_rattachement_entre_organisations(): void
    {
        $orgA = Organization::factory()->create();
        $userB = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('departments')->insert([
            'public_id' => fake()->uuid(),
            'organization_id' => $orgA->id,
            'name' => 'Informatique',
            'code' => 'INFO',
            'responsible_user_id' => $userB->id,
        ]);
    }
}
