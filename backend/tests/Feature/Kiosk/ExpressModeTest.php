<?php

namespace Tests\Feature\Kiosk;

use App\Models\AttendanceAnomaly;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Badge\BadgeTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpressModeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Lundi 28 décembre 2026, Douala (UTC+1).
        $this->travelTo(CarbonImmutable::parse('2026-12-28 07:00', 'Africa/Douala'));

        $this->admin = User::factory()->create();
        $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/devices', ['name' => 'Entrée'])->json('data.id');
        $code = $this->actingAs($this->admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();
        $this->token = $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->json('token');
    }

    /** @return array{0: Employee, 1: string} */
    private function employee(?string $schedule = 'standard', ?User $admin = null): array
    {
        $admin ??= $this->admin;
        $employee = Employee::factory()->create(['organization_id' => $admin->organization_id, 'first_name' => 'Martin']);
        if ($schedule) {
            $days = $schedule === 'night'
                ? collect(range(1, 7))->map(fn ($d) => ['weekday' => $d, 'start_time' => '22:00', 'end_time' => '06:00'])->all()
                : collect(range(1, 5))->map(fn ($d) => ['weekday' => $d, 'start_time' => '08:00', 'end_time' => '17:00'])->all();
            $id = $this->actingAs($admin)->postJson('/api/v1/admin/schedules', ['name' => $schedule.Str::random(4), 'days' => $days])->json('data.id');
            $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$id}/assignments", [
                'employee_ids' => [$employee->public_id], 'effective_from' => '2026-12-01',
            ])->assertOk();
        }
        $badgeId = $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');
        $this->app['auth']->forgetGuards();
        $badge = EmployeeBadge::withoutGlobalScopes()->where('public_id', $badgeId)->firstOrFail();

        return [$employee, app(BadgeTokenService::class)->tokenFor($badge)];
    }

    private function at(string $localTime): void
    {
        $this->travelTo(CarbonImmutable::parse($localTime, 'Africa/Douala'));
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('p.jpg', 640, 480);
    }

    /** @param array<string, mixed> $extra */
    private function punch(string $qr, string $type, array $extra = [], ?string $token = null)
    {
        $payload = [
            'qr' => $qr,
            'event_uuid' => (string) Str::uuid(),
            'event_type' => $type,
            'selection_mode' => 'auto',
            'occurred_at' => now()->toIso8601String(),
            'device_sequence' => ++$this->sequence,
            ...(in_array($type, ['arrival', 'departure'], true) && ! array_key_exists('photo', $extra) ? ['photo' => $this->photo()] : []),
            ...$extra,
        ];
        $payload = array_filter($payload, fn ($v) => $v !== null);

        return $this->withHeaders(['Authorization' => 'Device '.($token ?? $this->token), 'Accept' => 'application/json'])
            ->post('/api/v1/kiosk/attendance', $payload);
    }

    private function kiosk()
    {
        $this->flushHeaders();

        return $this->withHeaders(['Authorization' => 'Device '.$this->token, 'Accept' => 'application/json']);
    }

    public function test_reglages_du_mode_rapide_envoyes_au_kiosque(): void
    {
        $this->kiosk()->getJson('/api/v1/kiosk/config')->assertOk()
            ->assertJsonPath('settings.express_mode', 'peak')
            ->assertJsonPath('settings.express_windows', ['07:30-08:30', '16:30-17:30']);

        $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['express_mode' => 'always', 'express_windows' => ['07:00-09:00']])
            ->assertOk()->assertJsonPath('data.express_mode', 'always');
        $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['express_windows' => ['7h-9h']])
            ->assertStatus(422)->assertJsonValidationErrors('express_windows.0');
        $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['express_mode' => 'vite'])->assertStatus(422);
        $this->app['auth']->forgetGuards();

        $this->kiosk()->getJson('/api/v1/kiosk/config')->assertOk()
            ->assertJsonPath('settings.express_mode', 'always')
            ->assertJsonPath('settings.express_windows', ['07:00-09:00']);
    }

    public function test_pas_moi_signale_le_pointage_sans_l_effacer(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 07:58');
        $uuid = (string) Str::uuid();
        $this->punch($qr, 'arrival', ['event_uuid' => $uuid])->assertCreated();

        $this->at('2026-12-28 07:58:10');
        $this->kiosk()->postJson("/api/v1/kiosk/attendance/{$uuid}/dispute")->assertOk()->assertJsonPath('code', 'disputed');
        // Deuxième appui : une seule anomalie.
        $this->kiosk()->postJson("/api/v1/kiosk/attendance/{$uuid}/dispute")->assertOk();
        $this->assertSame(1, AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'disputed_on_kiosk')->where('severity', 'high')->count());
        $this->assertSame(1, AttendanceLog::withoutGlobalScopes()->count());

        // Trop tard, ou pointage inconnu de ce kiosque.
        $this->at('2026-12-28 07:59');
        $this->kiosk()->postJson("/api/v1/kiosk/attendance/{$uuid}/dispute")->assertStatus(422)->assertJsonPath('code', 'dispute_expired');
        $this->kiosk()->postJson('/api/v1/kiosk/attendance/'.Str::uuid().'/dispute')->assertNotFound();
    }
}
