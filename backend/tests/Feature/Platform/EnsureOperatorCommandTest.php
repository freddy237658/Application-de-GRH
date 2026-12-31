<?php

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnsureOperatorCommandTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, string> $vars */
    private function withAdminEnv(array $vars): void
    {
        foreach (['ADMIN_EMAIL', 'ADMIN_PASSWORD', 'ADMIN_FIRST_NAME', 'ADMIN_NAME'] as $key) {
            putenv(isset($vars[$key]) ? "{$key}={$vars[$key]}" : $key);
        }
    }

    protected function tearDown(): void
    {
        $this->withAdminEnv([]);
        parent::tearDown();
    }

    public function test_cree_le_superadmin_une_seule_fois_sans_ecraser_le_mot_de_passe(): void
    {
        $this->withAdminEnv(['ADMIN_EMAIL' => 'Ops@Innovtech.cm', 'ADMIN_PASSWORD' => 'Plateforme2026x', 'ADMIN_FIRST_NAME' => 'Ada', 'ADMIN_NAME' => 'Ngo']);
        $this->artisan('innov:operator:ensure')->assertSuccessful();

        $user = User::withoutGlobalScopes()->where('email', 'ops@innovtech.cm')->firstOrFail();
        $this->assertSame(UserRole::PlatformOperator, $user->role);
        $this->assertSame('Ada Ngo', $user->name);
        $this->assertNull($user->organization_id);
        $this->assertTrue(Hash::check('Plateforme2026x', $user->password));

        // Redéploiement avec un autre mot de passe dans l'environnement : le compte n'est pas touché.
        $this->withAdminEnv(['ADMIN_EMAIL' => 'ops@innovtech.cm', 'ADMIN_PASSWORD' => 'Autre2026motdepasse']);
        $this->artisan('innov:operator:ensure')->assertSuccessful();
        $this->assertSame(1, User::withoutGlobalScopes()->where('email', 'ops@innovtech.cm')->count());
        $this->assertTrue(Hash::check('Plateforme2026x', $user->fresh()?->password ?? ''));
    }

    public function test_sans_variables_ne_fait_rien_et_mot_de_passe_faible_refuse(): void
    {
        $this->withAdminEnv([]);
        $this->artisan('innov:operator:ensure')->assertSuccessful();

        $this->withAdminEnv(['ADMIN_EMAIL' => 'ops@innovtech.cm', 'ADMIN_PASSWORD' => 'court']);
        $this->artisan('innov:operator:ensure')->assertFailed();

        $this->assertSame(0, User::withoutGlobalScopes()->where('role', UserRole::PlatformOperator)->count());
    }
}
