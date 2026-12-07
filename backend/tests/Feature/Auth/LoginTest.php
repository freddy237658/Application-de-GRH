<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    /** En-têtes d'une requête venant du frontend (domaine « stateful » de Sanctum). */
    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    public function test_un_admin_se_connecte_et_recupere_son_profil(): void
    {
        $user = User::factory()->create(['email' => 'rh@exemple.cm']);

        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'RH@exemple.cm', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.email', 'rh@exemple.cm')
            ->assertJsonPath('user.id', $user->public_id)
            ->assertJsonPath('organization.id', $user->organization->public_id)
            ->assertJsonMissingPath('user.password');

        $this->spa()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.email', 'rh@exemple.cm');
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $user->id, 'organization_id' => $user->organization_id]);
    }

    public function test_mauvais_mot_de_passe_refuse_et_trace_sans_secret(): void
    {
        User::factory()->create(['email' => 'rh@exemple.cm']);

        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'rh@exemple.cm', 'password' => 'faux'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_credentials');

        $attempt = DB::table('failed_attempts')->first();
        $this->assertSame('login', $attempt->kind);
        $this->assertStringNotContainsString('rh@exemple.cm', $attempt->fingerprint);
        $this->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_compte_desactive_ou_organisation_suspendue_refuses(): void
    {
        User::factory()->disabled()->create(['email' => 'off@exemple.cm']);
        User::factory()->for(Organization::factory()->suspended())->create(['email' => 'susp@exemple.cm']);

        foreach (['off@exemple.cm', 'susp@exemple.cm'] as $email) {
            $this->spa()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'password'])->assertStatus(422);
        }
    }

    public function test_connexion_limitee_a_cinq_essais_par_minute(): void
    {
        User::factory()->create(['email' => 'rh@exemple.cm']);

        for ($i = 0; $i < 5; $i++) {
            $this->spa()->postJson('/api/v1/auth/login', ['email' => 'rh@exemple.cm', 'password' => 'faux'])->assertStatus(422);
        }
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'rh@exemple.cm', 'password' => 'password'])->assertStatus(429);
    }

    public function test_deconnexion(): void
    {
        $user = User::factory()->create();

        $this->spa()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->spa()->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);

        $this->app['auth']->forgetGuards();
        $this->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
