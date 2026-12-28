<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Badge\BadgeTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BadgeTest extends TestCase
{
    use RefreshDatabase;

    private function setUpOrg(): array
    {
        $admin = User::factory()->hr()->create();
        $employee = Employee::factory()->create(['organization_id' => $admin->organization_id, 'first_name' => 'Martin', 'last_name' => 'Kamga']);

        return [$admin, $employee];
    }

    public function test_emission_sans_jeton_brut_en_base(): void
    {
        [$admin, $employee] = $this->setUpOrg();

        $id = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.badge_number', 'B000001')
            ->assertJsonMissingPath('data.token_hash')
            ->json('data.id');

        $badge = EmployeeBadge::query()->where('public_id', $id)->firstOrFail();
        $token = app(BadgeTokenService::class)->tokenFor($badge);

        $this->assertMatchesRegularExpression('/^IPB1\.[A-Za-z0-9_-]{32}$/', $token);
        $this->assertSame(hash('sha256', $token), $badge->token_hash);
        // Le jeton brut n'apparaît nulle part en base.
        $dump = json_encode(DB::table('employee_badges')->get()).json_encode(DB::table('audit_logs')->get());
        $this->assertStringNotContainsString(substr($token, 5), (string) $dump);
        $this->assertDatabaseHas('audit_logs', ['action' => 'badge.issued']);
    }

    public function test_un_seul_badge_actif_et_renouvellement(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        $first = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")
            ->assertStatus(422)->assertJsonValidationErrors('employee');

        $second = $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$first}/renew")
            ->assertCreated()->assertJsonPath('data.badge_number', 'B000002')->json('data.id');

        $this->assertSame('replaced', EmployeeBadge::query()->where('public_id', $first)->firstOrFail()->status->value);
        $this->assertSame('active', EmployeeBadge::query()->where('public_id', $second)->firstOrFail()->status->value);
        $this->actingAs($admin)->getJson("/api/v1/admin/employees/{$employee->public_id}/badges")->assertJsonCount(2, 'data');
    }

    public function test_revocation_exige_un_motif(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        $id = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$id}/revoke")->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$id}/revoke", ['reason' => 'Badge perdu'])
            ->assertOk()->assertJsonPath('data.status', 'revoked')->assertJsonPath('data.revocation_reason', 'Badge perdu');
        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$id}/revoke", ['reason' => 'encore'])->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'badge.revoked']);

        // Après révocation, on peut émettre un nouveau badge.
        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->assertCreated();
    }

    public function test_employe_desactive_sans_badge(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        $employee->forceFill(['status' => 'inactive', 'deactivated_at' => now()])->save();

        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->assertStatus(422);
    }

    public function test_impression_pdf_et_suivi(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        $other = Employee::factory()->create(['organization_id' => $admin->organization_id]);
        $ids = [
            $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id'),
            $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$other->public_id}/badges")->json('data.id'),
        ];

        foreach (['card', 'a4'] as $format) {
            $response = $this->actingAs($admin)->post('/api/v1/admin/badges/print', ['badge_ids' => $ids, 'format' => $format], ['Accept' => 'application/json'])
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        }

        $this->assertSame(2, EmployeeBadge::query()->where('public_id', $ids[0])->value('print_count'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'badge.printed']);
    }

    public function test_impression_refuse_un_badge_revoque_ou_d_une_autre_organisation(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        $id = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$id}/revoke", ['reason' => 'Vol']);

        $this->actingAs($admin)->postJson('/api/v1/admin/badges/print', ['badge_ids' => [$id]])
            ->assertStatus(422)->assertJsonPath('code', 'badge_not_printable');

        [$otherAdmin, $otherEmployee] = $this->setUpOrg();
        $foreign = $this->actingAs($otherAdmin)->postJson("/api/v1/admin/employees/{$otherEmployee->public_id}/badges")->json('data.id');
        $this->actingAs($admin)->postJson('/api/v1/admin/badges/print', ['badge_ids' => [$foreign]])->assertStatus(422);
        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$foreign}/revoke", ['reason' => 'Test'])->assertNotFound();
        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$otherEmployee->public_id}/badges")->assertNotFound();
    }

    public function test_liste_et_filtres(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        Employee::factory()->count(2)->create(['organization_id' => $admin->organization_id]);
        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges");

        $this->actingAs($admin)->getJson('/api/v1/admin/badges')
            ->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('stats.active', 1)->assertJsonPath('stats.without_badge', 2);
        $this->actingAs($admin)->getJson('/api/v1/admin/badges?badge=none')->assertJsonCount(2, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/badges?badge=active')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee.full_name', 'Martin Kamga');
    }

    public function test_expiration_selon_parametre_et_tache_de_nuit(): void
    {
        [$admin, $employee] = $this->setUpOrg();
        DB::table('organization_settings')->where('organization_id', $admin->organization_id)->update(['badge_validity_days' => 30]);

        $id = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")
            ->assertJsonPath('data.status', 'active')->json('data.id');
        $this->assertNotNull(EmployeeBadge::query()->where('public_id', $id)->value('expires_at'));

        $this->travel(32)->days();
        $this->actingAs($admin)->getJson('/api/v1/admin/badges?badge=expired')->assertJsonCount(1, 'data');
        $this->artisan('innov:badges:expire')->assertSuccessful();
        $this->assertSame('expired', EmployeeBadge::query()->where('public_id', $id)->firstOrFail()->status->value);

        $this->actingAs($admin)->postJson("/api/v1/admin/badges/{$id}/renew")->assertCreated();
    }
}
