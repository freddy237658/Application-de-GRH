<?php

namespace Tests\Feature\Kiosk;

use App\Models\AttendanceAnomaly;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Badge\BadgeTokenService;
use App\Services\Zone\ZoneCheck;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ZoneGpsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private int $sequence = 0;

    private string $deviceId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Lundi 28 décembre 2026, Douala (UTC+1).
        $this->travelTo(CarbonImmutable::parse('2026-12-28 07:00', 'Africa/Douala'));

        $this->admin = User::factory()->create();
        $id = $this->deviceId = $this->actingAs($this->admin)->postJson('/api/v1/admin/devices', ['name' => 'Entrée'])->json('data.id');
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

    /** Zone : siège à Douala (Akwa), rayon 150 m. */
    private function setZone(int $radius = 150): void
    {
        $this->actingAs($this->admin)->putJson("/api/v1/admin/devices/{$this->deviceId}/zone", ['latitude' => 4.0511, 'longitude' => 9.7679, 'radius_m' => $radius])
            ->assertOk()->assertJsonPath('data.zone.radius_m', $radius);
        $this->app['auth']->forgetGuards();
    }

    private function policy(string $policy): void
    {
        $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['geofence_policy' => $policy])->assertOk();
        $this->app['auth']->forgetGuards();
    }

    /** @return array<string, mixed> */
    private function gps(float $lat, float $lng, float $accuracy = 15): array
    {
        return ['latitude' => $lat, 'longitude' => $lng, 'gps_accuracy_m' => $accuracy, 'gps_captured_at' => now()->toIso8601String()];
    }

    private function lastLog(): AttendanceLog
    {
        return AttendanceLog::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function zoneAnomalies(): int
    {
        return AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'out_of_zone')->count();
    }

    public function test_distance_haversine(): void
    {
        // Akwa → Bonanjo (Douala) : environ 1,3 km.
        $d = ZoneCheck::distance(4.0511, 9.7679, 4.0405, 9.7615);
        $this->assertEqualsWithDelta(1373, $d, 30);
    }

    public function test_politique_avertir_accepte_et_signale_hors_zone(): void
    {
        [, $qr] = $this->employee();
        $this->setZone();
        $this->at('2026-12-28 08:00');

        // Dans la zone (environ 40 m du centre).
        $this->punch($qr, 'arrival', $this->gps(4.0514, 9.7681))->assertCreated();
        $this->assertSame('inside', $this->lastLog()->zone_status);
        $this->assertSame(0, $this->zoneAnomalies());

        // Hors zone (1,4 km) : accepté, signalé.
        $this->at('2026-12-28 12:00');
        $this->punch($qr, 'break_start', $this->gps(4.0405, 9.7615))->assertCreated()->assertJsonPath('status', 'accepted');
        $this->assertSame('outside', $this->lastLog()->zone_status);
        $this->assertEqualsWithDelta(1373, $this->lastLog()->zone_distance_m, 30);
        $this->assertSame(1, $this->zoneAnomalies());

        // Mesure trop floue (précision 2 km) : pas de conclusion, pas d'anomalie.
        $this->at('2026-12-28 13:00');
        $this->punch($qr, 'break_end', $this->gps(4.0405, 9.7615, 2000))->assertCreated();
        $this->assertSame('imprecise', $this->lastLog()->zone_status);

        // Sans position : jamais bloquant, pas d'anomalie en « avertir ».
        $this->at('2026-12-28 17:00');
        $this->punch($qr, 'departure')->assertCreated();
        $this->assertSame('no_position', $this->lastLog()->zone_status);
        $this->assertSame(1, $this->zoneAnomalies());

        $this->actingAs($this->admin)->getJson('/api/v1/admin/attendance/logs?date=2026-12-28')->assertOk()
            ->assertJsonPath('data.2.zone.status', 'outside');
        // La page Kiosques montre la dernière position et l'état de la zone.
        $this->actingAs($this->admin)->getJson("/api/v1/admin/devices/{$this->deviceId}")->assertOk()
            ->assertJsonPath('data.last_position.zone_status.status', 'imprecise');
    }

    public function test_politique_refuser_bloque_hors_zone_mais_pas_sans_position(): void
    {
        [, $qr] = $this->employee();
        $this->setZone();
        $this->policy('block');
        $this->at('2026-12-28 08:00');

        $this->punch($qr, 'arrival', $this->gps(4.0405, 9.7615))->assertStatus(422)->assertJsonPath('code', 'out_of_zone');
        $this->assertSame(0, AttendanceLog::withoutGlobalScopes()->count());

        // Sans position : accepté, mais signalé (faible).
        $this->punch($qr, 'arrival')->assertCreated();
        $this->assertSame(1, AttendanceAnomaly::withoutGlobalScopes()->where('anomaly_type', 'out_of_zone')->where('severity', 'low')->count());

        // Hors ligne et hors zone : conservé en conflit pour les RH, avec la position.
        $this->at('2026-12-28 12:00');
        $this->punch($qr, 'break_start', [...$this->gps(4.0405, 9.7615), 'was_offline' => 1])->assertOk()->assertJsonPath('status', 'conflict');
        $log = $this->lastLog();
        $this->assertSame('conflict', $log->processing_status);
        $this->assertSame('outside', $log->zone_status);
        $this->assertNotNull($log->latitude);
    }

    public function test_sans_zone_ou_politique_off_aucun_controle_et_heartbeat_memorise_la_position(): void
    {
        [, $qr] = $this->employee();
        $this->at('2026-12-28 08:00');
        $this->punch($qr, 'arrival', $this->gps(4.0405, 9.7615))->assertCreated();
        $this->assertNull($this->lastLog()->zone_status);
        $this->assertNotNull($this->lastLog()->latitude);

        $this->at('2026-12-28 08:05');
        $this->withHeaders(['Authorization' => 'Device '.$this->token])
            ->postJson('/api/v1/kiosk/heartbeat', ['queue_size' => 0, ...$this->gps(4.0512, 9.7680, 12)])->assertOk();
        $this->setZone(100);
        $this->actingAs($this->admin)->getJson("/api/v1/admin/devices/{$this->deviceId}")->assertOk()
            ->assertJsonPath('data.last_position.accuracy_m', 12)
            ->assertJsonPath('data.last_position.zone_status.status', 'inside');

        $this->policy('off');
        $this->at('2026-12-28 12:00');
        $this->punch($qr, 'break_start', $this->gps(4.0405, 9.7615))->assertCreated();
        $this->assertNull($this->lastLog()->zone_status);

        // Validation et isolation.
        $this->actingAs($this->admin)->putJson("/api/v1/admin/devices/{$this->deviceId}/zone", ['latitude' => 95, 'longitude' => 9, 'radius_m' => 5])->assertStatus(422);
        $other = User::factory()->create();
        $this->actingAs($other)->putJson("/api/v1/admin/devices/{$this->deviceId}/zone", ['latitude' => 4, 'longitude' => 9, 'radius_m' => 100])->assertNotFound();
        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/devices/{$this->deviceId}/zone")->assertOk()->assertJsonPath('data.zone', null);
    }
}
