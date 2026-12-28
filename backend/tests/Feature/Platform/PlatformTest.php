<?php

namespace Tests\Feature\Platform;

use App\Models\Device;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    private function operator(): User
    {
        return User::factory()->platformOperator()->create(['email' => 'ops@innovtech.cm', 'password' => 'Plateforme2026x']);
    }

    public function test_connexions_separees_operateur_et_organisation(): void
    {
        $this->operator();
        $admin = User::factory()->create(['email' => 'admin@org.cm', 'password' => 'Organisation2026x']);

        // L'opérateur ne passe pas par la connexion des organisations…
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'ops@innovtech.cm', 'password' => 'Plateforme2026x'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_credentials');
        // … et un administrateur d'organisation ne passe pas par celle de la plateforme.
        $this->spa()->postJson('/api/v1/platform/auth/login', ['email' => 'admin@org.cm', 'password' => 'Organisation2026x'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_credentials');

        $this->spa()->postJson('/api/v1/platform/auth/login', ['email' => 'OPS@innovtech.cm', 'password' => 'Plateforme2026x'])
            ->assertOk()->assertJsonPath('user.role', 'platform_operator');
        $this->spa()->getJson('/api/v1/platform/auth/me')->assertOk();
        $this->spa()->getJson('/api/v1/admin/organization')->assertForbidden()->assertJsonPath('code', 'organization_required');
        $this->assertDatabaseHas('audit_logs', ['action' => 'platform.login', 'actor_type' => 'operator']);

        $this->actingAs($admin)->getJson('/api/v1/platform/organizations')->assertForbidden()->assertJsonPath('code', 'platform_only');
    }

    public function test_espace_plateforme_exige_une_session(): void
    {
        $this->getJson('/api/v1/platform/dashboard')->assertUnauthorized();
    }

    public function test_connexion_plateforme_limitee(): void
    {
        $this->operator();
        for ($i = 0; $i < 5; $i++) {
            $this->spa()->postJson('/api/v1/platform/auth/login', ['email' => 'ops@innovtech.cm', 'password' => 'mauvais'])->assertStatus(422);
        }
        $this->spa()->postJson('/api/v1/platform/auth/login', ['email' => 'ops@innovtech.cm', 'password' => 'Plateforme2026x'])->assertStatus(429);
    }

    public function test_creer_une_organisation_et_inviter_son_administrateur(): void
    {
        Notification::fake();
        $operator = $this->operator();

        $id = $this->actingAs($operator)->postJson('/api/v1/platform/organizations', [
            'name' => 'Hôtel Akwa', 'timezone' => 'Africa/Douala', 'city' => 'Douala', 'contact_phone' => '+237 6 99 00 11 22',
            'admin_name' => 'Mme Ngo', 'admin_email' => 'Ngo@Akwa.cm',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'hotel-akwa')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.admin.email', 'ngo@akwa.cm')
            ->assertJsonPath('data.admin.status', 'invited')
            ->json('data.id');

        $organization = Organization::query()->where('public_id', $id)->firstOrFail();
        $this->assertNotNull($organization->settings);
        $admin = User::withoutGlobalScopes()->where('email', 'ngo@akwa.cm')->firstOrFail();
        $this->assertSame($organization->id, $admin->organization_id);
        $this->assertSame('org_admin', $admin->role->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.invited', 'organization_id' => $organization->id, 'actor_type' => 'operator']);

        // L'administrateur active son compte depuis le lien reçu et arrive dans son espace.
        $token = '';
        Notification::assertSentTo($admin, UserInvitation::class, function (UserInvitation $n) use ($admin, &$token) {
            $mail = $n->toMail($admin);
            parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $q);
            $token = $q['token'];

            return str_contains(implode(' ', $mail->introLines), '(INNOVTECH)');
        });

        $this->app['auth']->forgetGuards();
        $this->spa()->postJson('/api/v1/auth/invitations/accept', [
            'token' => $token, 'password' => 'Akwa2026motdepasse', 'password_confirmation' => 'Akwa2026motdepasse',
        ])->assertOk()->assertJsonPath('organization.name', 'Hôtel Akwa');
        $this->spa()->getJson('/api/v1/admin/organization')->assertOk();
    }

    public function test_validation_de_la_creation(): void
    {
        $operator = $this->operator();
        User::factory()->create(['email' => 'pris@org.cm']);
        Organization::factory()->create(['slug' => 'deja-pris']);

        $this->actingAs($operator)->postJson('/api/v1/platform/organizations', [
            'name' => 'X', 'slug' => 'Deja Pris', 'timezone' => 'Mars/Olympus', 'admin_name' => 'A', 'admin_email' => 'PRIS@org.cm',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'slug', 'timezone', 'admin_name', 'admin_email']);

        $this->actingAs($operator)->postJson('/api/v1/platform/organizations', [
            'name' => 'Clinique', 'slug' => 'deja-pris', 'timezone' => 'Africa/Douala', 'admin_name' => 'Dr Ebo', 'admin_email' => 'ebo@clinique.cm',
        ])->assertUnprocessable()->assertJsonPath('errors.slug.0', 'Cet identifiant est déjà pris.');
    }

    public function test_liste_recherche_et_fiche(): void
    {
        $operator = $this->operator();
        $akwa = Organization::factory()->create(['name' => 'Hôtel Akwa', 'city' => 'Douala']);
        Organization::factory()->suspended()->create(['name' => 'Clinique Bastos', 'city' => 'Yaoundé']);
        User::factory()->for($akwa)->create(['name' => 'Mme Ngo']);
        $device = new Device(['name' => 'Entrée']);
        $device->forceFill(['organization_id' => $akwa->id, 'status' => 'active', 'token_hash' => hash('sha256', 'x'), 'last_seen_at' => now()])->save();

        $this->actingAs($operator)->getJson('/api/v1/platform/organizations?q=douala')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Hôtel Akwa')
            ->assertJsonPath('data.0.users_count', 1)
            ->assertJsonPath('data.0.devices_count', 1);
        $this->getJson('/api/v1/platform/organizations?status=suspended')->assertJsonCount(1, 'data')->assertJsonPath('data.0.status_label', 'Suspendue');

        $this->getJson("/api/v1/platform/organizations/{$akwa->public_id}")
            ->assertOk()
            ->assertJsonPath('stats.devices_online', 1)
            ->assertJsonPath('users.0.name', 'Mme Ngo');

        $this->getJson('/api/v1/platform/dashboard')
            ->assertOk()->assertJsonPath('organizations_active', 1)->assertJsonPath('organizations_suspended', 1)->assertJsonPath('devices_online', 1);

        $this->getJson('/api/v1/platform/organizations/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/v1/platform/organizations/1')->assertNotFound();
    }

    public function test_suspendre_coupe_l_acces_puis_reactiver(): void
    {
        $operator = $this->operator();
        $organization = Organization::factory()->create();
        $admin = User::factory()->for($organization)->create(['email' => 'admin@org.cm', 'password' => 'Organisation2026x']);

        $this->actingAs($operator)->postJson("/api/v1/platform/organizations/{$organization->public_id}/suspend", ['reason' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/platform/organizations/{$organization->public_id}/suspend", ['reason' => 'Abonnement impayé'])
            ->assertOk()->assertJsonPath('data.status', 'suspended')->assertJsonPath('data.suspension_reason', 'Abonnement impayé');
        $this->postJson("/api/v1/platform/organizations/{$organization->public_id}/suspend", ['reason' => 'Encore une fois'])
            ->assertUnprocessable()->assertJsonPath('code', 'already_suspended');

        // Session ouverte coupée, nouvelle connexion refusée.
        $this->actingAs($admin)->getJson('/api/v1/admin/organization')->assertForbidden()->assertJsonPath('code', 'organization_suspended');
        $this->app['auth']->forgetGuards();
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'admin@org.cm', 'password' => 'Organisation2026x'])->assertStatus(422);

        $this->actingAs($operator)->postJson("/api/v1/platform/organizations/{$organization->public_id}/activate")
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.suspension_reason', null);
        $this->actingAs($admin->fresh())->getJson('/api/v1/admin/organization')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.suspended', 'organization_id' => $organization->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.reactivated', 'organization_id' => $organization->id]);
    }

    public function test_modifier_inviter_un_admin_et_renvoyer(): void
    {
        Notification::fake();
        $operator = $this->operator();
        $organization = Organization::factory()->create(['name' => 'Ancien nom']);
        $other = Organization::factory()->create();
        $foreign = User::factory()->for($other)->create(['status' => 'invited']);

        $this->actingAs($operator)->putJson("/api/v1/platform/organizations/{$organization->public_id}", [
            'name' => 'Nouveau nom', 'slug' => $organization->slug, 'timezone' => 'Africa/Lagos', 'city' => 'Bafoussam',
        ])->assertOk()->assertJsonPath('data.name', 'Nouveau nom')->assertJsonPath('data.timezone', 'Africa/Lagos');

        $this->putJson("/api/v1/platform/organizations/{$organization->public_id}", [
            'name' => 'Nom', 'timezone' => 'Africa/Douala', 'admin_email' => 'x@y.cm',
        ])->assertUnprocessable()->assertJsonValidationErrors('admin_email');

        $userId = $this->postJson("/api/v1/platform/organizations/{$organization->public_id}/admins", ['name' => 'Jean Fotso', 'email' => 'jean@org.cm'])
            ->assertCreated()->assertJsonPath('data.role', 'org_admin')->assertJsonPath('data.status', 'invited')->json('data.id');

        $this->postJson("/api/v1/platform/organizations/{$organization->public_id}/users/{$userId}/resend-invitation")->assertOk();
        Notification::assertSentToTimes(User::withoutGlobalScopes()->where('public_id', $userId)->firstOrFail(), UserInvitation::class, 2);

        // Un compte d'une autre organisation n'est pas accessible par cette fiche.
        $this->postJson("/api/v1/platform/organizations/{$organization->public_id}/users/{$foreign->public_id}/resend-invitation")->assertNotFound();
    }
}
