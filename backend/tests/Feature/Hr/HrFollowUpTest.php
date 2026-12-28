<?php

namespace Tests\Feature\Hr;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Models\WorkSession;
use App\Services\Badge\BadgeTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class HrFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->at('2026-12-28 07:00');
        $this->admin = User::factory()->create();
        $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/devices', ['name' => 'Entrée'])->json('data.id');
        $code = $this->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();
        $this->token = $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->json('token');
    }

    private function at(string $local): void
    {
        $this->travelTo(CarbonImmutable::parse($local, 'Africa/Douala'));
    }

    /** @return array{0: Employee, 1: string} */
    private function employee(): array
    {
        $employee = Employee::factory()->create(['organization_id' => $this->admin->organization_id]);
        $schedule = $this->actingAs($this->admin)->postJson('/api/v1/admin/schedules', [
            'name' => 'Journée '.Str::random(4),
            'days' => collect(range(1, 5))->map(fn ($d) => ['weekday' => $d, 'start_time' => '08:00', 'end_time' => '17:00'])->all(),
        ])->json('data.id');
        $this->postJson("/api/v1/admin/schedules/{$schedule}/assignments", ['employee_ids' => [$employee->public_id], 'effective_from' => '2026-12-01'])->assertOk();
        $badgeId = $this->postJson("/api/v1/admin/employees/{$employee->public_id}/badges")->json('data.id');
        $this->app['auth']->forgetGuards();

        return [$employee, app(BadgeTokenService::class)->tokenFor(EmployeeBadge::withoutGlobalScopes()->where('public_id', $badgeId)->firstOrFail())];
    }

    private function punch(string $qr, string $type, bool $photo = true): string
    {
        $uuid = (string) Str::uuid();
        $payload = ['qr' => $qr, 'event_uuid' => $uuid, 'event_type' => $type, 'selection_mode' => 'auto', 'occurred_at' => now()->toIso8601String(), 'device_sequence' => ++$this->sequence];
        if ($photo && in_array($type, ['arrival', 'departure'], true)) {
            $payload['photo'] = UploadedFile::fake()->image('p.jpg', 640, 480);
        }
        $this->flushHeaders()->withHeaders(['Authorization' => 'Device '.$this->token, 'Accept' => 'application/json'])
            ->post('/api/v1/kiosk/attendance', $payload)->assertCreated();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $uuid;
    }

    public function test_retard_justifie_apres_pointage_et_decision_historisee(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:25');
        $arrival = $this->punch($qr, 'arrival');

        $this->actingAs($this->admin)->getJson('/api/v1/admin/attendance/punctuality?kind=late&from=2026-12-28&to=2026-12-28')
            ->assertOk()->assertJsonPath('summary.count', 1)->assertJsonPath('summary.unjustified', 1)
            ->assertJsonPath('data.0.minutes', 25)->assertJsonPath('data.0.event', $arrival);

        $this->postJson("/api/v1/admin/attendance/logs/{$arrival}/justifications", ['kind' => 'early_leave', 'reason' => 'Embouteillage', 'channel' => 'oral'])
            ->assertStatus(422)->assertJsonPath('code', 'kind_mismatch');
        $id = $this->postJson("/api/v1/admin/attendance/logs/{$arrival}/justifications", ['kind' => 'late', 'reason' => 'Embouteillage au pont du Wouri', 'channel' => 'oral'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson("/api/v1/admin/attendance/logs/{$arrival}/justifications", ['kind' => 'late', 'reason' => 'Doublon', 'channel' => 'oral'])
            ->assertStatus(422)->assertJsonPath('code', 'already_pending');

        $this->getJson('/api/v1/admin/justifications?status=pending')->assertJsonPath('pending', 1)->assertJsonPath('data.0.employee.id', $employee->public_id);
        $this->postJson("/api/v1/admin/justifications/{$id}/review", ['decision' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson("/api/v1/admin/justifications/{$id}/review", ['decision' => 'justified'])
            ->assertOk()->assertJsonPath('data.status', 'justified')->assertJsonPath('data.review.by', $this->admin->name);
        $this->postJson("/api/v1/admin/justifications/{$id}/review", ['decision' => 'rejected', 'note' => 'x'])->assertStatus(422)->assertJsonPath('code', 'already_reviewed');

        // Le retard factuel reste visible.
        $this->getJson('/api/v1/admin/attendance/punctuality?kind=late&from=2026-12-28&to=2026-12-28')
            ->assertJsonPath('data.0.minutes', 25)->assertJsonPath('data.0.justification.status', 'justified')->assertJsonPath('summary.unjustified', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'justification.justified']);
    }

    public function test_regularisation_corrige_sans_toucher_au_pointage_brut(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:40');
        $arrival = $this->punch($qr, 'arrival');
        $this->at('2026-12-28 17:00');
        $this->punch($qr, 'departure');
        $session = WorkSession::withoutGlobalScopes()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(40, $session->late_minutes);

        // L'employé était arrivé à 08:05 mais la tablette était en panne : les RH corrigent.
        $this->actingAs($this->admin)->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'arrival', 'source_event' => $arrival,
            'corrected_time' => '2026-12-28T08:05', 'reason' => 'Tablette en panne, arrivée confirmée par le chef de poste',
        ])->assertCreated();

        $session->refresh();
        $this->assertSame(5, $session->late_minutes);
        $this->assertSame(0, $session->late_over_tolerance_minutes);
        $this->assertSame(535, $session->net_minutes);
        // Le pointage brut garde son heure d'origine.
        $this->assertSame('2026-12-28 07:40:00', AttendanceLog::withoutGlobalScopes()->where('event_uuid', $arrival)->firstOrFail()->occurred_at->format('Y-m-d H:i:s'));

        $this->getJson("/api/v1/admin/attendance/sessions/{$session->public_id}")
            ->assertOk()
            ->assertJsonPath('data.timeline.0.source', 'kiosk')
            ->assertJsonPath('data.timeline.0.original_time', '2026-12-28T07:40:00+00:00')
            ->assertJsonPath('data.timeline.0.adjustment.reason', 'Tablette en panne, arrivée confirmée par le chef de poste')
            ->assertJsonPath('data.late_minutes', 0);
        $this->getJson('/api/v1/admin/attendance-adjustments')->assertJsonPath('data.0.kind', 'correction');
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.adjusted']);
    }

    public function test_regularisation_ajoute_un_depart_oublie_et_refuse_les_doublons(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival');
        $this->at('2026-12-29 09:00');

        $this->actingAs($this->admin)->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'arrival', 'service_date' => '2026-12-28', 'corrected_time' => '2026-12-28T08:01', 'reason' => 'Doublon volontaire',
        ])->assertStatus(422)->assertJsonPath('code', 'use_correction');
        $this->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'departure', 'service_date' => '2026-12-28', 'corrected_time' => '2026-12-27T17:00', 'reason' => 'Mauvaise date',
        ])->assertStatus(422)->assertJsonPath('code', 'time_out_of_day');
        $this->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'departure', 'service_date' => '2026-12-28', 'corrected_time' => '2026-12-28T17:10', 'reason' => 'Départ oublié, confirmé par le responsable',
        ])->assertCreated();

        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'state' => 'closed', 'net_minutes' => 550, 'is_complete' => true]);
        $this->getJson('/api/v1/admin/attendance-adjustments')->assertJsonPath('data.0.kind', 'addition');

        // Journée entièrement oubliée : arrivée puis départ ajoutés sur une date sans session.
        $this->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'arrival', 'service_date' => '2026-12-29', 'corrected_time' => '2026-12-29T08:00', 'reason' => 'Badge oublié à la maison',
        ])->assertCreated();
        $this->assertDatabaseHas('work_sessions', ['employee_id' => $employee->id, 'service_date' => '2026-12-29', 'state' => 'working', 'late_minutes' => 0]);
    }

    public function test_anomalies_traitees_avec_note_et_sessions_ouvertes_detectees(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival', photo: false);

        $id = $this->actingAs($this->admin)->getJson('/api/v1/admin/anomalies')
            ->assertOk()->assertJsonPath('counts.open', 1)->assertJsonPath('data.0.type', 'missing_photo')->json('data.0.id');

        $this->patchJson("/api/v1/admin/anomalies/{$id}", ['status' => 'resolved'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson("/api/v1/admin/anomalies/{$id}", ['status' => 'resolved', 'note' => 'Identité vérifiée par la réception'])
            ->assertOk()->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.resolution.by', $this->admin->name);
        $this->getJson('/api/v1/admin/anomalies')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/anomalies?status=resolved')->assertJsonCount(1, 'data');

        // Toujours au travail 15 h plus tard : « arrivée sans départ », une seule fois.
        $this->at('2026-12-28 23:30');
        $this->artisan('innov:attendance:detect-open')->assertSuccessful();
        $this->artisan('innov:attendance:detect-open')->assertSuccessful();
        $this->assertSame(1, DB::table('attendance_anomalies')->where('anomaly_type', 'open_session')->count());

        $this->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('present', 1)->assertJsonPath('anomalies_open', 1)->assertJsonPath('devices.0.name', 'Entrée');
        $this->getJson("/api/v1/admin/employees/{$employee->public_id}/attendance?month=2026-12")
            ->assertOk()->assertJsonPath('summary.days', 1)->assertJsonPath('data.0.open_anomalies', 1);
    }

    public function test_isolation_entre_organisations(): void
    {
        [$employee, $qr] = $this->employee();
        $this->at('2026-12-28 08:30');
        $arrival = $this->punch($qr, 'arrival', photo: false);
        $session = WorkSession::withoutGlobalScopes()->firstOrFail();
        $anomaly = DB::table('attendance_anomalies')->value('public_id');

        $other = User::factory()->create();
        $this->actingAs($other)->getJson("/api/v1/admin/attendance/sessions/{$session->public_id}")->assertNotFound();
        $this->patchJson("/api/v1/admin/anomalies/{$anomaly}", ['status' => 'ignored', 'note' => 'Intrusion'])->assertNotFound();
        $this->postJson("/api/v1/admin/attendance/logs/{$arrival}/justifications", ['kind' => 'late', 'reason' => 'Intrusion', 'channel' => 'oral'])->assertNotFound();
        $this->postJson('/api/v1/admin/attendance-adjustments', [
            'employee' => $employee->public_id, 'event_type' => 'departure', 'corrected_time' => '2026-12-28T17:00', 'reason' => 'Intrusion test',
        ])->assertNotFound();
        $this->getJson("/api/v1/admin/employees/{$employee->public_id}/attendance")->assertNotFound();
        $this->getJson('/api/v1/admin/anomalies')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/dashboard')->assertJsonPath('present', 0);
    }
}
