<?php

namespace Tests\Feature\Kiosk;

use App\Models\AttendanceAnomaly;
use App\Models\AttendanceLog;
use App\Models\DeviceSyncBatch;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Models\WorkSession;
use App\Services\Badge\BadgeTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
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

    /** Événement de la file locale, envoyé plus tard dans un lot. */
    private function queued(string $qr, string $type, string $at, string $batch, array $extra = [])
    {
        return $this->punch($qr, $type, ['occurred_at' => CarbonImmutable::parse($at, 'Africa/Douala')->toIso8601String(), 'was_offline' => 1, 'batch_uuid' => $batch, ...$extra]);
    }

    public function test_file_hors_ligne_synchronisee_dans_un_lot_sans_doublon(): void
    {
        [$employee, $qr] = $this->employee();
        $batch = (string) Str::uuid();

        // Coupure de 08:00 à 13:00 : la tablette a gardé arrivée, pause, retour ; envoi à 13:05.
        $this->at('2026-12-28 13:05');
        $uuid = (string) Str::uuid();
        $this->queued($qr, 'arrival', '2026-12-28 08:04', $batch, ['event_uuid' => $uuid, 'clock_offset_seconds' => 12])->assertCreated()->assertJsonPath('status', 'accepted');
        $this->queued($qr, 'break_start', '2026-12-28 12:00', $batch)->assertCreated();
        $this->queued($qr, 'break_end', '2026-12-28 12:45', $batch)->assertCreated();
        // Réponse perdue : la tablette renvoie le même événement.
        $this->queued($qr, 'arrival', '2026-12-28 08:04', $batch, ['event_uuid' => $uuid, 'device_sequence' => 1])->assertOk()->assertJsonPath('status', 'duplicate');

        $log = AttendanceLog::withoutGlobalScopes()->where('event_uuid', $uuid)->firstOrFail();
        $this->assertTrue($log->was_offline);
        $this->assertSame(12, $log->clock_skew_seconds);
        // Heure déclarée et heure de réception restent distinctes.
        $this->assertSame('2026-12-28 07:04', $log->occurred_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-28 12:05', $log->received_at->utc()->format('Y-m-d H:i'));
        $this->assertSame(0, AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'suspicious_clock')->count());

        $session = WorkSession::withoutGlobalScopes()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame('working', $session->state->value);

        $b = DeviceSyncBatch::withoutGlobalScopes()->where('batch_uuid', $batch)->firstOrFail();
        $this->assertSame([4, 3, 1, 0, 'processed'], [$b->events_count, $b->accepted_count, $b->duplicate_count, $b->conflict_count, $b->status]);
        $this->assertSame($log->sync_batch_id, $b->id);
    }

    public function test_conflits_hors_ligne_conserves_et_valides_par_les_rh(): void
    {
        [$employee, $qr] = $this->employee();
        $batch = (string) Str::uuid();

        // En ligne : arrivée 08:00.
        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival')->assertCreated();
        // Hors ligne sur une autre tablette (simulée) : seconde arrivée à 08:02 -> refus serveur -> conflit conservé.
        $this->at('2026-12-28 10:00');
        $this->queued($qr, 'arrival', '2026-12-28 08:02', $batch)->assertOk()->assertJsonPath('status', 'conflict')->assertJsonPath('code', 'already_arrived');

        // Badge révoqué pendant la coupure : le départ hors ligne est conservé en conflit.
        $badge = EmployeeBadge::withoutGlobalScopes()->where('employee_id', $employee->id)->firstOrFail();
        $this->at('2026-12-28 17:30');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/badges/{$badge->public_id}/revoke", ['reason' => 'Perdu'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->at('2026-12-28 17:45');
        // Pause pointée avant la révocation (17:30 côté serveur) : acceptée, le badge était valable à ce moment-là.
        $this->queued($qr, 'break_start', '2026-12-28 12:00', $batch)->assertCreated()->assertJsonPath('status', 'accepted');
        $this->queued($qr, 'break_end', '2026-12-28 12:40', $batch)->assertCreated();
        $this->queued($qr, 'departure', '2026-12-28 17:31', $batch)->assertOk()->assertJsonPath('status', 'conflict')->assertJsonPath('code', 'badge_revoked');
        // Badge inconnu : refusé (rien à rattacher), compté dans le lot.
        $this->queued('IPB1.inconnu-inconnu-inconnu-inconnu', 'break_start', '2026-12-28 12:00', $batch)->assertStatus(422)->assertJsonPath('code', 'badge_unknown');

        $this->assertSame(2, AttendanceLog::withoutGlobalScopes()->where('processing_status', 'conflict')->count());
        $b = DeviceSyncBatch::withoutGlobalScopes()->where('batch_uuid', $batch)->firstOrFail();
        $this->assertSame([5, 2, 2, 1, 'partial'], [$b->events_count, $b->accepted_count, $b->conflict_count, $b->rejected_count, $b->status]);

        // Le conflit n'entre pas dans les calculs : la journée reste ouverte.
        $session = WorkSession::withoutGlobalScopes()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame('working', $session->state->value);

        // Administration : les conflits sont visibles et se tranchent.
        $list = $this->actingAs($this->admin)->getJson('/api/v1/admin/anomalies?type=sync_conflict')->assertOk();
        $this->assertCount(2, $list->json('data'));
        $departure = collect($list->json('data'))->firstWhere('event.type', 'departure');
        $arrival = collect($list->json('data'))->firstWhere('event.type', 'arrival');
        $this->assertTrue($departure['event']['was_offline']);

        $this->postJson("/api/v1/admin/anomalies/{$departure['id']}/accept-event", ['note' => 'Départ confirmé par le vigile'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $session->refresh();
        $this->assertSame('closed', $session->state->value);
        $this->assertSame('2026-12-28 16:31', $session->closed_at->utc()->format('Y-m-d H:i'));
        // Une seconde arrivée ne se valide pas : elle s'écarte avec une note.
        $this->postJson("/api/v1/admin/anomalies/{$arrival['id']}/accept-event", ['note' => 'Doublon'])->assertStatus(422)->assertJsonPath('code', 'use_correction');
        $this->patchJson("/api/v1/admin/anomalies/{$arrival['id']}", ['status' => 'ignored', 'note' => 'Doublon de la tablette'])->assertOk();

        $sync = $this->getJson('/api/v1/admin/sync-batches')->assertOk();
        $this->assertSame('partial', $sync->json('data.0.status'));
        $this->assertSame(4, $sync->json('devices.0.offline_events_7d'));
    }

    public function test_horloge_decalee_hors_ligne_et_numerotation_reprise(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 09:00');
        $this->queued($qr, 'arrival', '2026-12-28 08:30', (string) Str::uuid(), ['clock_offset_seconds' => -400])->assertCreated();
        $this->assertSame(1, AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'suspicious_clock')->count());

        // Le registre transmet l'état de présence pour proposer la bonne action hors ligne.
        $this->withHeaders(['Authorization' => 'Device '.$this->token])->getJson('/api/v1/kiosk/registry')->assertOk()
            ->assertJsonPath('presence.0.state', 'working')->assertJsonPath('presence.0.service_date', '2026-12-28');

        // Après réenrôlement, la tablette reprend après le dernier numéro reçu.
        $this->withHeaders(['Authorization' => 'Device '.$this->token])->getJson('/api/v1/kiosk/config')->assertOk()->assertJsonPath('last_sequence', 1);
    }

    public function test_un_lot_ne_se_partage_pas_entre_kiosques(): void
    {
        [, $qr] = $this->employee();
        $batch = (string) Str::uuid();
        $this->at('2026-12-28 09:00');
        $this->queued($qr, 'arrival', '2026-12-28 08:30', $batch)->assertCreated();

        $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/devices', ['name' => 'Atelier'])->json('data.id');
        $code = $this->actingAs($this->admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")->json('code');
        $this->app['auth']->forgetGuards();
        $other = $this->postJson('/api/v1/kiosk/pair', ['code' => $code])->json('token');
        $this->flushHeaders();
        $this->punch($qr, 'break_start', ['was_offline' => 1, 'batch_uuid' => $batch], $other)->assertStatus(409)->assertJsonPath('code', 'batch_conflict');
    }
}
