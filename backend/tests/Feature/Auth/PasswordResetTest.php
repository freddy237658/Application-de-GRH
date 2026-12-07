<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_lien_envoye_et_mot_de_passe_change(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'rh@exemple.cm']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'rh@exemple.cm'])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token, $user) {
            $token = $notification->token;

            return str_contains($notification->toMail($user)->actionUrl, '/reset-password?token=');
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'rh@exemple.cm',
            'password' => 'NouveauMotDePasse2027',
            'password_confirmation' => 'NouveauMotDePasse2027',
        ])->assertOk();

        $this->assertTrue(Hash::check('NouveauMotDePasse2027', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'actor_id' => $user->id]);
    }

    public function test_adresse_inconnue_meme_reponse(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu@exemple.cm'])->assertOk();
    }

    public function test_jeton_invalide_refuse(): void
    {
        User::factory()->create(['email' => 'rh@exemple.cm']);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'faux',
            'email' => 'rh@exemple.cm',
            'password' => 'NouveauMotDePasse2027',
            'password_confirmation' => 'NouveauMotDePasse2027',
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_reset_token');
    }
}
