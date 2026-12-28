<?php

namespace Tests\Feature\Kiosk;

use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Badge\BadgeTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KioskTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: string, 2: string} admin, id du kiosque, jeton */
    private function pairedKiosk(?User $admin = null): array
    {
        $admin ??= User::factory()->create();
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/devices', ['name' => 'Accueil'])->json('data.id');
        $code = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();

        $token = $this->postJson('/api/v1/kiosk/pair', ['code' => strtolower($code), 'app_version' => '0.2.0'])
            ->assertOk()->assertJsonPath('device.name', 'Accueil')->json('token');

        return [$admin, $id, $token];
    }

    private function device(string $token): static
    {
        return $this->withHeaders(['Authorization' => 'Device '.$token]);
    }

    private function badgeFor(User $admin, array $employeeAttrs = []): array
    {
        $employee = Employee::factory()->create(['organization_id' => $admin->organization_id, ...$employeeAttrs]);
        $id = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');
        $this->app['auth']->forgetGuards();
        $badge = EmployeeBadge::withoutGlobalScopes()->where('public_id', $id)->firstOrFail();

        return [$employee, $badge, app(BadgeTokenService::class)->tokenFor($badge)];
    }

    public function test_jumelage_puis_config_et_heartbeat(): void
    {
        [$admin, $id, $token] = $this->pairedKiosk();
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseMissing('devices', ['token_hash' => $token]);
        $this->assertDatabaseHas('devices', ['public_id' => $id, 'status' => 'active', 'token_hash' => hash('sha256', $token)]);

        $this->device($token)->getJson('/api/v1/kiosk/config')
            ->assertOk()->assertJsonPath('organization.name', $admin->organization->name)->assertJsonPath('settings.registry_ttl_hours', 24);

        $this->device($token)->postJson('/api/v1/kiosk/heartbeat', [
            'app_version' => '0.2.1', 'queue_size' => 3, 'device_time' => now()->addMinutes(5)->toIso8601String(),
        ])->assertOk()->assertJsonPath('clock_suspect', true);

        $this->actingAs($admin)->getJson("/api/v1/admin/devices/{$id}")
            ->assertJsonPath('data.online', true)->assertJsonPath('data.app_version', '0.2.1')->assertJsonPath('data.last_known_queue_size', 3);
    }

    public function test_code_a_usage_unique_et_expirant(): void
    {
        $admin = User::factory()->create();
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/devices', ['name' => 'Accueil A'])->json('data.id');
        $code = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->assertOk();
        $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->assertStatus(422)->assertJsonPath('code', 'invalid_pairing_code');

        $code2 = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/kiosk/pair', ['code' => $code2])->assertStatus(422);
        $this->assertSame(2, DB::table('failed_attempts')->where('kind', 'pairing')->count());
    }

    public function test_jumelage_limite_a_cinq_essais_par_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/kiosk/pair', ['code' => 'AAAA-AAAA'])->assertStatus(422);
        }
        $this->postJson('/api/v1/kiosk/pair', ['code' => 'AAAA-AAAA'])->assertStatus(429);
    }

    public function test_kiosque_revoque_ne_peut_plus_echanger(): void
    {
        [$admin, $id, $token] = $this->pairedKiosk();

        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/revoke")->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->app['auth']->forgetGuards();

        foreach (['getJson' => '/api/v1/kiosk/config', 'postJson' => '/api/v1/kiosk/heartbeat'] as $method => $url) {
            $this->device($token)->{$method}($url)->assertUnauthorized()->assertJsonPath('code', 'device_revoked');
        }
        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->assertStatus(422);
    }

    public function test_rejumeler_invalide_l_ancien_jeton(): void
    {
        [$admin, $id, $old] = $this->pairedKiosk();
        $code = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();
        $new = $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->json('token');

        $this->device($old)->getJson('/api/v1/kiosk/config')->assertUnauthorized();
        $this->device($new)->getJson('/api/v1/kiosk/config')->assertOk();
    }

    public function test_identites_separees(): void
    {
        [$admin, , $token] = $this->pairedKiosk();

        // Session admin refusée sur le kiosque ; jeton kiosque refusé sur l'admin.
        $this->actingAs($admin)->getJson('/api/v1/kiosk/config')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->device($token)->getJson('/api/v1/admin/organization')->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/v1/admin/organization')->assertUnauthorized();
    }

    public function test_registre_et_resolution_des_badges(): void
    {
        [$admin, , $token] = $this->pairedKiosk();
        [$employee, $badge, $qr] = $this->badgeFor($admin, ['first_name' => 'Martin', 'last_name' => 'Kamga']);
        [, $revoked, $revokedQr] = $this->badgeFor($admin);
        $revoked->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
        [$inactive, , $inactiveQr] = $this->badgeFor($admin);
        $inactive->forceFill(['status' => 'inactive', 'deactivated_at' => now()])->save();

        $registry = $this->device($token)->getJson('/api/v1/kiosk/registry')->assertOk();
        $registry->assertJsonCount(1, 'badges')
            ->assertJsonPath('badges.0.hash', hash('sha256', $qr))
            ->assertJsonPath('badges.0.employee.name', 'Martin Kamga')
            ->assertJsonMissingPath('badges.0.employee.phone');
        $this->assertEqualsCanonicalizing(['badge_revoked', 'employee_inactive'], collect($registry->json('refused'))->pluck('reason')->all());

        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => $qr])
            ->assertOk()->assertJsonPath('employee.id', $employee->public_id);
        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => $revokedQr])->assertStatus(422)->assertJsonPath('code', 'badge_revoked');
        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => $inactiveQr])->assertStatus(422)->assertJsonPath('code', 'employee_inactive');
        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => 'https://exemple.com'])->assertStatus(422)->assertJsonPath('code', 'badge_unknown');
    }

    public function test_badge_d_une_autre_organisation_inconnu(): void
    {
        [, , $token] = $this->pairedKiosk();
        [, , $foreignQr] = $this->badgeFor(User::factory()->create());

        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => $foreignQr])
            ->assertStatus(422)->assertJsonPath('code', 'badge_unknown');
        $this->assertDatabaseHas('failed_attempts', ['kind' => 'badge', 'reason' => 'other_org']);
    }

    public function test_trop_de_badges_invalides(): void
    {
        [, , $token] = $this->pairedKiosk();
        for ($i = 0; $i < 10; $i++) {
            $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => 'IPB1.'.str_repeat('x', 32)])->assertStatus(422);
        }
        $this->device($token)->postJson('/api/v1/kiosk/badges/resolve', ['qr' => 'IPB1.'.str_repeat('x', 32)])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_invalid_badges');
    }
}
