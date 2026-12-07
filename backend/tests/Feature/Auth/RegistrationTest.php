<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserToken;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'organization_name' => 'Boulangerie du Centre',
            'name' => 'Awa Mbarga',
            'email' => 'Awa@Boulangerie.cm',
            'password' => 'MotDePasse2026',
            'password_confirmation' => 'MotDePasse2026',
            'accept_terms' => true,
        ], $override);
    }

    public function test_inscription_fermee_par_defaut(): void
    {
        config(['innovpointage.self_registration' => false]);

        $this->getJson('/api/v1/auth/config')->assertJsonPath('self_registration', false);
        $this->spa()->postJson('/api/v1/auth/register', $this->payload())
            ->assertForbidden()->assertJsonPath('code', 'registration_closed');
        $this->assertDatabaseCount('organizations', 0);
    }

    public function test_inscription_cree_organisation_admin_et_demande_confirmation(): void
    {
        config(['innovpointage.self_registration' => true]);
        Notification::fake();

        $this->spa()->postJson('/api/v1/auth/register', $this->payload())
            ->assertCreated()
            ->assertJsonPath('user.email', 'awa@boulangerie.cm')
            ->assertJsonPath('user.role', 'org_admin')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('organization.slug', 'boulangerie-du-centre');

        $user = User::withoutGlobalScopes()->where('email', 'awa@boulangerie.cm')->firstOrFail();
        $this->assertDatabaseHas('organization_settings', ['organization_id' => $user->organization_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.provisioned', 'organization_id' => $user->organization_id]);

        // Connecté, mais l'espace admin attend la confirmation de l'adresse.
        $this->spa()->getJson('/api/v1/auth/me')->assertOk();
        $this->spa()->getJson('/api/v1/admin/organization')->assertForbidden()->assertJsonPath('code', 'email_unverified');

        $token = null;
        Notification::assertSentTo($user, VerifyEmailAddress::class, function (VerifyEmailAddress $n) use ($user, &$token) {
            $url = $n->toMail($user)->actionUrl;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $token = $q['token'];

            return str_starts_with($url, config('app.url').'/verify-email?token=');
        });

        $this->postJson('/api/v1/auth/verify-email', ['token' => $token])->assertOk();
        $this->app['auth']->forgetGuards(); // nouvelle requête : le compte est relu en base
        $this->spa()->getJson('/api/v1/admin/organization')->assertOk();

        // Lien à usage unique.
        $this->postJson('/api/v1/auth/verify-email', ['token' => $token])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_verification_token');
    }

    public function test_slug_unique_et_email_deja_pris(): void
    {
        config(['innovpointage.self_registration' => true]);
        Notification::fake();

        $this->spa()->postJson('/api/v1/auth/register', $this->payload())->assertCreated();
        $this->spa()->postJson('/api/v1/auth/logout')->assertOk();

        $this->spa()->postJson('/api/v1/auth/register', $this->payload(['email' => 'awa@boulangerie.cm']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->spa()->postJson('/api/v1/auth/register', $this->payload(['email' => 'autre@boulangerie.cm']))
            ->assertCreated()->assertJsonPath('organization.slug', 'boulangerie-du-centre-2');
    }

    public function test_mot_de_passe_faible_et_conditions_refuses(): void
    {
        config(['innovpointage.self_registration' => true]);

        $this->spa()->postJson('/api/v1/auth/register', $this->payload([
            'password' => 'court', 'password_confirmation' => 'court', 'accept_terms' => false,
        ]))->assertStatus(422)->assertJsonValidationErrors(['password', 'accept_terms']);
    }

    public function test_lien_de_confirmation_expire_et_renvoi(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')->assertOk();
        $this->assertSame(1, UserToken::query()->where('user_id', $user->id)->whereNull('used_at')->count());

        $plain = null;
        Notification::assertSentTo($user, VerifyEmailAddress::class, function (VerifyEmailAddress $n) use ($user, &$plain) {
            parse_str((string) parse_url($n->toMail($user)->actionUrl, PHP_URL_QUERY), $q);
            $plain = $q['token'];

            return true;
        });

        $this->travel(49)->hours();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $plain])->assertStatus(422);
        $this->assertNull($user->fresh()->email_verified_at);
    }
}
