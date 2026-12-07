<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    private function invitationToken(User $user): string
    {
        $token = '';
        Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $n) use ($user, &$token) {
            parse_str((string) parse_url($n->toMail($user)->actionUrl, PHP_URL_QUERY), $q);
            $token = $q['token'];

            return true;
        });

        return $token;
    }

    public function test_admin_invite_un_rh_qui_active_son_compte(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['name' => 'Admin Org']);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/users', [
            'name' => 'Paul Essomba', 'email' => 'Paul@Org.cm', 'role' => 'hr',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'invited')
            ->assertJsonPath('data.email', 'paul@org.cm')
            ->json('data.id');

        $invited = User::query()->where('public_id', $id)->firstOrFail();
        $token = $this->invitationToken($invited);

        // Pas de connexion possible avant activation.
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'paul@org.cm', 'password' => 'Nouveau2026x'])->assertStatus(422);

        $this->getJson("/api/v1/auth/invitations/{$token}")
            ->assertOk()->assertJsonPath('email', 'paul@org.cm')->assertJsonPath('organization', $admin->organization->name);

        $this->spa()->postJson('/api/v1/auth/invitations/accept', [
            'token' => $token, 'password' => 'Nouveau2026x', 'password_confirmation' => 'Nouveau2026x',
        ])->assertOk()->assertJsonPath('user.status', 'active')->assertJsonPath('user.email_verified', true);

        $this->spa()->getJson('/api/v1/admin/organization')->assertOk();
        $this->getJson("/api/v1/auth/invitations/{$token}")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.invitation_accepted', 'actor_id' => $invited->id]);
    }

    public function test_renvoi_invalide_l_ancien_lien(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $invited = User::factory()->invited()->hr()->create(['organization_id' => $admin->organization_id]);

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$invited->public_id}/resend-invitation")->assertOk();
        $first = $this->invitationToken($invited);
        Notification::fake();
        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$invited->public_id}/resend-invitation")->assertOk();
        $second = $this->invitationToken($invited);

        $this->getJson("/api/v1/auth/invitations/{$first}")->assertNotFound();
        $this->getJson("/api/v1/auth/invitations/{$second}")->assertOk();
    }

    public function test_un_rh_ne_peut_pas_gerer_les_comptes(): void
    {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr)->getJson('/api/v1/admin/users')->assertOk();
        $this->actingAs($hr)->postJson('/api/v1/admin/users', ['name' => 'X Y', 'email' => 'x@y.cm', 'role' => 'hr'])
            ->assertForbidden()->assertJsonPath('code', 'admin_required');
    }

    public function test_admin_ne_peut_ni_se_retrograder_ni_se_desactiver(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$admin->public_id}", ['name' => 'Moi', 'role' => 'hr'])
            ->assertStatus(422)->assertJsonPath('code', 'cannot_modify_self');
        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$admin->public_id}/deactivate")
            ->assertStatus(422);
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$admin->public_id}", ['name' => 'Nouveau nom', 'role' => 'org_admin'])
            ->assertOk()->assertJsonPath('data.name', 'Nouveau nom');
    }

    public function test_desactivation_coupe_l_acces_et_reactivation(): void
    {
        $admin = User::factory()->create();
        $hr = User::factory()->hr()->create(['organization_id' => $admin->organization_id]);

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$hr->public_id}/deactivate")->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->actingAs($hr->fresh())->getJson('/api/v1/admin/organization')->assertForbidden();

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$hr->public_id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$hr->public_id}", ['name' => 'RH', 'role' => 'org_admin'])
            ->assertOk()->assertJsonPath('data.role', 'org_admin');
    }

    public function test_isolation_entre_organisations(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->hr()->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$other->public_id}/deactivate")->assertNotFound();
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$other->public_id}", ['name' => 'X', 'role' => 'hr'])->assertNotFound();
        $this->assertSame('active', $other->fresh()->status->value);
    }

    public function test_adresse_deja_utilisee_et_role_interdit(): void
    {
        $admin = User::factory()->create(['email' => 'admin@org.cm']);

        $this->actingAs($admin)->postJson('/api/v1/admin/users', ['name' => 'Doublon', 'email' => 'ADMIN@org.cm', 'role' => 'platform_operator'])
            ->assertStatus(422)->assertJsonValidationErrors(['email', 'role']);
    }
}
