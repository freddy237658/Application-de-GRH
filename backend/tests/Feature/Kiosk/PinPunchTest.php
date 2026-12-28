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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PinPunchTest extends TestCase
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

    private function resolve(string $qr)
    {
        return $this->withHeaders(['Authorization' => 'Device '.$this->token])->postJson('/api/v1/kiosk/badges/resolve', ['qr' => $qr]);
    }

    private function kiosk()
    {
        $this->flushHeaders();

        return $this->withHeaders(['Authorization' => 'Device '.$this->token, 'Accept' => 'application/json']);
    }

    private function givePin(Employee $employee): string
    {
        $pin = $this->actingAs($this->admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/pin")->assertCreated()->json('pin');
        $this->app['auth']->forgetGuards();

        return $pin;
    }

    private function punchWithTicket(string $ticket, string $type, array $extra = [])
    {
        return $this->punch('', $type, ['qr' => null, 'pin_ticket' => $ticket, 'photo' => $this->photo(), ...$extra]);
    }

    public function test_badge_oublie_matricule_et_code_puis_photo_obligatoire(): void
    {
        [$employee] = $this->employee();
        $pin = $this->givePin($employee);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $pin);
        $this->assertNotSame($pin, $employee->fresh()->pin_hash);
        // L'administration ne revoit jamais le code.
        $this->actingAs($this->admin)->getJson("/api/v1/admin/employees/{$employee->public_id}")->assertOk()
            ->assertJsonPath('data.pin.set', true)->assertJsonMissingPath('data.pin_hash');
        $this->app['auth']->forgetGuards();

        $this->at('2026-12-28 08:05');
        $r = $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => strtolower($employee->employee_number), 'pin' => $pin])->assertOk()
            ->assertJsonPath('presence.proposed', 'arrival')->assertJsonPath('employee.first_name', 'Martin');
        $ticket = $r->json('pin_ticket');

        // Sans photo : refus (seule preuve d'identité sans badge).
        $this->punchWithTicket($ticket, 'break_start', ['photo' => null])->assertStatus(422);
        $this->punchWithTicket($ticket, 'arrival')->assertCreated()->assertJsonPath('status', 'accepted')->assertJsonPath('event.capture_status', 'captured');

        $log = AttendanceLog::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertNull($log->badge_id);
        $this->assertSame('pin', DB::table('attendance_logs')->where('id', $log->id)->value('identification_method'));
        $this->assertSame(1, AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'pin_punch')->count());
        $this->actingAs($this->admin)->getJson('/api/v1/admin/attendance/logs?date=2026-12-28')->assertOk()
            ->assertJsonPath('data.0.identification', 'pin');

        // Le ticket ne vaut que 5 minutes et que pour ce kiosque.
        $this->at('2026-12-28 08:20');
        $this->punchWithTicket($ticket, 'break_start')->assertStatus(422)->assertJsonPath('code', 'pin_ticket_invalid');
        $this->punchWithTicket('faux.ticket', 'break_start')->assertStatus(422)->assertJsonPath('code', 'pin_ticket_invalid');
    }

    public function test_cinq_erreurs_bloquent_le_code_sans_reveler_le_matricule(): void
    {
        [$employee] = $this->employee();
        $pin = $this->givePin($employee);
        $wrong = $pin === '9090' ? '9191' : '9090';

        $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => 'INCONNU', 'pin' => '1357'])->assertStatus(422)->assertJsonPath('code', 'pin_invalid');
        foreach (range(1, 4) as $i) {
            $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => $employee->employee_number, 'pin' => $wrong])->assertStatus(422)->assertJsonPath('code', 'pin_invalid');
        }
        // Le limiteur du kiosque (5 par minute) est atteint : on avance d'une minute.
        $this->travel(2)->minutes();
        $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => $employee->employee_number, 'pin' => $wrong])->assertStatus(423)->assertJsonPath('code', 'pin_locked');
        $this->travel(2)->minutes();
        // Même le bon code est refusé pendant le blocage.
        $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => $employee->employee_number, 'pin' => $pin])->assertStatus(423);
        $this->assertSame(7, DB::table('failed_attempts')->where('kind', 'pin')->count());

        // Les RH donnent un nouveau code : le blocage tombe.
        $new = $this->givePin($employee);
        $this->travel(2)->minutes();
        $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => $employee->employee_number, 'pin' => $new])->assertOk();
    }

    public function test_desactivation_et_isolation(): void
    {
        [$employee] = $this->employee();
        $pin = $this->givePin($employee);

        // Option désactivée par l'organisation.
        $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['pin_fallback_enabled' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->kiosk()->postJson('/api/v1/kiosk/pin/resolve', ['employee_number' => $employee->employee_number, 'pin' => $pin])->assertStatus(403);

        // Une autre organisation ne voit pas l'employé.
        $other = User::factory()->create();
        $this->actingAs($other)->postJson("/api/v1/admin/employees/{$employee->public_id}/pin")->assertNotFound();
        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/employees/{$employee->public_id}/pin")->assertNoContent();
        $this->assertNull($employee->fresh()->pin_hash);
    }
}
