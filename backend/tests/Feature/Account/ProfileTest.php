<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    public function test_modifier_son_nom_sans_mot_de_passe(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/auth/profile', ['name' => 'Nouveau Nom', 'email' => $user->email])
            ->assertOk()->assertJsonPath('user.name', 'Nouveau Nom');
    }

    public function test_changer_d_adresse_exige_le_mot_de_passe_et_une_confirmation(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/auth/profile', ['name' => $user->name, 'email' => 'neuf@org.cm'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->actingAs($user)->putJson('/api/v1/auth/profile', ['name' => $user->name, 'email' => 'neuf@org.cm', 'current_password' => 'password'])
            ->assertOk()->assertJsonPath('user.email_verified', false);

        Notification::assertSentTo($user, VerifyEmailAddress::class);
        $this->actingAs($user->fresh())->getJson('/api/v1/admin/organization')->assertJsonPath('code', 'email_unverified');
    }

    public function test_changer_de_mot_de_passe_deconnecte_les_autres_sessions(): void
    {
        $user = User::factory()->create(['email' => 'moi@org.cm']);

        // Deux appareils connectés.
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'moi@org.cm', 'password' => 'password'])->assertOk();
        $this->spa()->getJson('/api/v1/auth/me')->assertOk();
        $otherDevice = $this->app['session']->getId();
        $otherHash = $this->app['session']->get('password_hash_web');
        $this->assertNotNull($otherHash);

        $this->spa()->putJson('/api/v1/auth/password', [
            'current_password' => 'faux', 'password' => 'Nouveau2026x', 'password_confirmation' => 'Nouveau2026x',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->spa()->putJson('/api/v1/auth/password', [
            'current_password' => 'password', 'password' => 'Nouveau2026x', 'password_confirmation' => 'Nouveau2026x',
        ])->assertOk();

        $this->assertTrue(Hash::check('Nouveau2026x', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_changed_at);
        // Session courante conservée.
        $this->spa()->getJson('/api/v1/auth/me')->assertOk();

        // L'autre appareil garde l'ancienne empreinte : il est déconnecté.
        $this->app['auth']->forgetGuards();
        $this->withSession(['password_hash_web' => $otherHash, 'login_web_'.sha1('Illuminate\Auth\SessionGuard') => $user->id])
            ->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertNotEmpty($otherDevice);
    }

    public function test_deconnecter_les_autres_appareils_exige_le_mot_de_passe(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/logout-other-devices', ['password' => 'faux'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->actingAs($user)->postJson('/api/v1/auth/logout-other-devices', ['password' => 'password'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.other_sessions_closed', 'actor_id' => $user->id]);
    }

    public function test_compte_desactive_en_cours_de_session(): void
    {
        $user = User::factory()->disabled()->create();

        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'account_disabled');
    }
}
