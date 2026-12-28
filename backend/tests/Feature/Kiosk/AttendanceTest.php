<?php

namespace Tests\Feature\Kiosk;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Badge\BadgeTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceTest extends TestCase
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

    public function test_journee_complete_avec_retard_pause_et_photos(): void
    {
        [$employee, $qr] = $this->employee();

        $this->resolve($qr)->assertOk()->assertJsonPath('presence.state', 'absent')->assertJsonPath('presence.proposed', 'arrival');

        // Arrivée 08:17 : retard 17 min, dont 7 au-delà de la tolérance (exemple du cahier §5.3).
        $this->at('2026-12-28 08:17');
        $this->punch($qr, 'arrival')->assertCreated()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('session.late_minutes', 17)
            ->assertJsonPath('event.capture_status', 'captured')
            ->assertJsonPath('message', 'Bonjour Martin, arrivée enregistrée à 08:17.');
        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'late_minutes' => 17, 'late_over_tolerance_minutes' => 7, 'state' => 'working']);

        $this->resolve($qr)->assertJsonPath('presence.state', 'working')->assertJsonPath('presence.proposed', null)
            ->assertJsonPath('presence.allowed', ['break_start', 'departure']);

        $this->at('2026-12-28 12:00');
        $this->punch($qr, 'break_start')->assertCreated()->assertJsonPath('event.capture_status', 'not_required');
        $this->resolve($qr)->assertJsonPath('presence.proposed', 'break_end');
        $this->at('2026-12-28 12:45');
        $this->punch($qr, 'break_end')->assertCreated();

        $this->at('2026-12-28 17:02');
        $this->punch($qr, 'departure')->assertCreated()->assertJsonPath('session.state', 'closed');

        // 08:17 → 17:02 = 525 min, moins 45 min de pause.
        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'break_minutes' => 45, 'net_minutes' => 480, 'is_complete' => true, 'early_leave_minutes' => 0]);
        $this->assertSame(2, DB::table('attendance_photos')->where('status', 'stored')->count());
        $path = DB::table('attendance_photos')->value('private_path');
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith("attendance/{$employee->organization_id}/2026/12/", $path);

        $this->resolve($qr)->assertJsonPath('presence.state', 'closed')->assertJsonPath('presence.allowed', []);
        $this->at('2026-12-28 17:30');
        $this->punch($qr, 'departure')->assertStatus(422)->assertJsonPath('code', 'already_departed');
        $this->punch($qr, 'arrival')->assertStatus(422)->assertJsonPath('code', 'already_departed');
    }

    public function test_transitions_refusees(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');

        $this->punch($qr, 'break_start')->assertStatus(422)->assertJsonPath('code', 'not_arrived');
        $this->punch($qr, 'break_end')->assertStatus(422)->assertJsonPath('code', 'no_open_break');
        $this->punch($qr, 'arrival')->assertCreated();
        $this->punch($qr, 'arrival')->assertStatus(422)->assertJsonPath('code', 'already_arrived');
        $this->punch($qr, 'break_end')->assertStatus(422)->assertJsonPath('code', 'no_open_break');
        $this->punch($qr, 'break_start')->assertCreated();
        $this->punch($qr, 'break_start')->assertStatus(422)->assertJsonPath('code', 'already_on_break');
        // Départ avec pause ouverte : refusé par défaut (politique require_close).
        $this->punch($qr, 'departure')->assertStatus(422)->assertJsonPath('code', 'break_open');
        $this->assertSame(2, AttendanceLog::withoutGlobalScopes()->count());
    }

    public function test_depart_avec_pause_ouverte_fermee_automatiquement_si_configure(): void
    {
        [$employee, $qr] = $this->employee();
        DB::table('organization_settings')->where('organization_id', $this->admin->organization_id)->update(['break_on_departure_policy' => 'auto_close']);

        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival')->assertCreated();
        $this->at('2026-12-28 16:30');
        $this->punch($qr, 'break_start')->assertCreated();
        $this->at('2026-12-28 17:00');
        $this->punch($qr, 'departure')->assertCreated();
        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'break_minutes' => 30, 'net_minutes' => 510, 'is_complete' => true]);
    }

    public function test_idempotence_et_sequence(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');
        $uuid = (string) Str::uuid();

        $this->punch($qr, 'arrival', ['event_uuid' => $uuid])->assertCreated()->assertJsonPath('status', 'accepted');
        // Même événement renvoyé (réseau coupé avant la réponse) : même résultat, aucun doublon.
        $this->punch($qr, 'arrival', ['event_uuid' => strtoupper($uuid)])->assertOk()->assertJsonPath('status', 'duplicate')->assertJsonPath('event.id', $uuid);
        $this->assertSame(1, AttendanceLog::withoutGlobalScopes()->count());

        $this->punch($qr, 'break_start', ['device_sequence' => 1])->assertStatus(409)->assertJsonPath('code', 'sequence_reused');
    }

    public function test_depart_sans_arrivee_hors_horaire_et_photo_manquante(): void
    {
        [$employee, $qr] = $this->employee();
        [$free, $freeQr] = $this->employee(null);

        $this->at('2026-12-28 17:05');
        $this->resolve($qr)->assertJsonPath('presence.allowed', ['arrival', 'departure']);
        $this->punch($qr, 'departure', ['selection_mode' => 'manual', 'photo' => null])->assertCreated()->assertJsonPath('event.capture_status', 'missing');
        $this->assertDatabaseHas('attendance_anomalies', ['employee_id' => $employee->id, 'anomaly_type' => 'departure_without_arrival', 'severity' => 'high']);
        $this->assertDatabaseHas('attendance_anomalies', ['employee_id' => $employee->id, 'anomaly_type' => 'missing_photo']);
        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'state' => 'closed', 'opened_at' => null, 'is_complete' => false]);

        // Employé sans horaire : accepté et signalé hors horaire.
        $this->punch($freeQr, 'arrival')->assertCreated()->assertJsonPath('session.is_off_schedule', true);
        $this->assertDatabaseHas('attendance_anomalies', ['employee_id' => $free->id, 'anomaly_type' => 'off_schedule']);
    }

    public function test_photo_obligatoire_si_la_politique_bloque(): void
    {
        [, $qr] = $this->employee();
        DB::table('organization_settings')->where('organization_id', $this->admin->organization_id)->update(['photo_missing_policy' => 'block']);
        $this->at('2026-12-28 08:00');

        $this->punch($qr, 'arrival', ['photo' => null])->assertStatus(422)->assertJsonPath('code', 'photo_required');
        $this->punch($qr, 'arrival', ['photo' => UploadedFile::fake()->create('x.png', 10, 'image/png')])->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertSame(0, AttendanceLog::withoutGlobalScopes()->count());
    }

    public function test_horaire_de_nuit_depart_apres_minuit(): void
    {
        [$employee, $qr] = $this->employee('night');

        $this->at('2026-12-28 22:05');
        $this->punch($qr, 'arrival')->assertCreated();
        $this->at('2026-12-29 06:00');
        $this->resolve($qr)->assertJsonPath('presence.state', 'working');
        $this->punch($qr, 'departure')->assertCreated();

        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'service_date' => '2026-12-28', 'net_minutes' => 475, 'late_minutes' => 5]);
    }

    public function test_horloge_suspecte_et_gps(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');

        $this->punch($qr, 'arrival', [
            'occurred_at' => now()->subMinutes(4)->toIso8601String(),
            'latitude' => 4.0511, 'longitude' => 9.7679, 'gps_accuracy_m' => 12.5,
        ])->assertCreated();
        $this->assertDatabaseHas('attendance_anomalies', ['employee_id' => $employee->id, 'anomaly_type' => 'suspicious_clock']);
        $this->assertDatabaseHas('attendance_logs', ['employee_id' => $employee->id, 'latitude' => 4.0511, 'clock_skew_seconds' => -240]);

        $this->punch($qr, 'break_start', ['occurred_at' => now()->addMinutes(10)->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('occurred_at');
    }

    public function test_badges_refuses_et_isolation(): void
    {
        [, $qr] = $this->employee();
        $other = User::factory()->create();
        [, $foreignQr] = $this->employee('standard', $other);

        $this->at('2026-12-28 08:00');
        $this->punch($foreignQr, 'arrival')->assertStatus(422)->assertJsonPath('code', 'badge_unknown');
        $this->punch('IPB1.'.str_repeat('a', 32), 'arrival')->assertStatus(422)->assertJsonPath('code', 'badge_unknown');
        $this->assertSame(0, AttendanceLog::withoutGlobalScopes()->count());

        // Sans jeton d'appareil, ou avec une session admin : refusé.
        $this->flushHeaders()->withHeaders(['Accept' => 'application/json'])->post('/api/v1/kiosk/attendance', ['qr' => $qr])->assertUnauthorized();
        $this->flushHeaders()->actingAs($this->admin)->postJson('/api/v1/kiosk/attendance', ['qr' => $qr])->assertUnauthorized();
    }

    public function test_journal_brut_immuable(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival')->assertCreated();

        $this->expectException(QueryException::class);
        DB::table('attendance_logs')->update(['event_type' => 'departure']);
    }

    public function test_presence_journal_et_photo_cote_administration(): void
    {
        [$martin, $qr] = $this->employee();
        [$absent] = $this->employee();
        $this->at('2026-12-28 08:20');
        $uuid = (string) Str::uuid();
        $this->punch($qr, 'arrival', ['event_uuid' => $uuid])->assertCreated();
        $this->flushHeaders();

        $this->actingAs($this->admin)->getJson('/api/v1/admin/attendance/presence')
            ->assertOk()
            ->assertJsonPath('stats.present', 1)
            ->assertJsonPath('stats.absent', 1)
            ->assertJsonPath('stats.late', 1);

        $this->getJson('/api/v1/admin/attendance/logs?date=2026-12-28')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $uuid)
            ->assertJsonPath('data.0.type_label', 'Arrivée')
            ->assertJsonPath('data.0.late_minutes', 20)
            ->assertJsonPath('data.0.has_photo', true);

        $this->get("/api/v1/admin/attendance/logs/{$uuid}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.photo_viewed']);

        // Une autre organisation ne voit ni le pointage ni la photo.
        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/api/v1/admin/attendance/logs?date=2026-12-28')->assertJsonCount(0, 'data');
        $this->actingAs($other)->get("/api/v1/admin/attendance/logs/{$uuid}/photo")->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/admin/attendance/presence')->assertJsonPath('stats.present', 0);
    }
}
