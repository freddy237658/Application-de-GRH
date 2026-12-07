<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Schedule\ScheduleResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkScheduleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function standard(string $name = 'Standard'): array
    {
        return [
            'name' => $name,
            'days' => collect(range(1, 5))->map(fn ($d) => [
                'weekday' => $d, 'start_time' => '08:00', 'end_time' => '17:00',
                'breaks' => [['start_time' => '12:00', 'end_time' => '13:00']],
            ])->all(),
        ];
    }

    private function createSchedule(User $admin, array $payload): string
    {
        return $this->actingAs($admin)->postJson('/api/v1/admin/schedules', $payload)->assertCreated()->json('data.id');
    }

    public function test_creer_un_horaire_avec_jours_et_pauses(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/schedules', $this->standard())
            ->assertCreated()
            ->assertJsonCount(5, 'data.days')
            ->assertJsonPath('data.days.0.start_time', '08:00')
            ->assertJsonPath('data.days.0.breaks.0.end_time', '13:00')
            ->assertJsonPath('data.crosses_midnight', false);
    }

    public function test_validation_des_jours_et_pauses(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/schedules', [
            'name' => 'Mauvais',
            'days' => [
                ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '08:00'],
                ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '17:00', 'breaks' => [['start_time' => '13:00', 'end_time' => '12:00']]],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['days.0.end_time', 'days.1.weekday', 'days.1.breaks.0.end_time']);
    }

    public function test_horaire_de_nuit(): void
    {
        $admin = User::factory()->create();
        $id = $this->createSchedule($admin, ['name' => 'Nuit', 'days' => [['weekday' => 1, 'start_time' => '22:00', 'end_time' => '06:00']]]);

        $this->actingAs($admin)->getJson("/api/v1/admin/schedules/{$id}")->assertJsonPath('data.crosses_midnight', true);
    }

    public function test_changement_d_horaire_sans_alteration_retroactive(): void
    {
        $admin = User::factory()->create();
        $employee = Employee::factory()->for($admin->organization)->create();
        $standard = $this->createSchedule($admin, $this->standard());
        $late = $this->createSchedule($admin, ['name' => 'Décalé', 'days' => [['weekday' => 1, 'start_time' => '10:00', 'end_time' => '19:00']]]);

        $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$standard}/assignments", [
            'employee_ids' => [$employee->public_id], 'effective_from' => '2026-11-01',
        ])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$late}/assignments", [
            'employee_ids' => [$employee->public_id], 'effective_from' => '2026-12-07',
        ])->assertOk();

        $this->actingAs($admin)->getJson("/api/v1/admin/employees/{$employee->public_id}")
            ->assertJsonCount(2, 'data.schedule_assignments')
            ->assertJsonPath('data.schedule_assignments.1.effective_to', '2026-12-06');

        $resolver = app(ScheduleResolver::class);
        // Lundi 30 novembre : ancien horaire, 08:00 à Douala = 07:00 UTC.
        $this->assertSame('2026-11-30 07:00', $resolver->for($employee, '2026-11-30', 'Africa/Douala')->start->format('Y-m-d H:i'));
        // Lundi 7 décembre : nouvel horaire, 10:00 à Douala = 09:00 UTC.
        $this->assertSame('2026-12-07 09:00', $resolver->for($employee, '2026-12-07', 'Africa/Douala')->start->format('Y-m-d H:i'));
        // Samedi : pas de travail prévu.
        $this->assertNull($resolver->for($employee, '2026-12-05', 'Africa/Douala'));
    }

    public function test_affectation_qui_chevauche_une_affectation_future_refusee(): void
    {
        $admin = User::factory()->create();
        $employee = Employee::factory()->for($admin->organization)->create();
        $id = $this->createSchedule($admin, $this->standard());

        $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$id}/assignments", ['employee_ids' => [$employee->public_id], 'effective_from' => '2027-01-01'])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$id}/assignments", ['employee_ids' => [$employee->public_id], 'effective_from' => '2026-12-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    }

    public function test_affectation_collective_par_departement(): void
    {
        $admin = User::factory()->create();
        $dept = Department::factory()->for($admin->organization)->create();
        Employee::factory()->for($admin->organization)->count(3)->create(['department_id' => $dept->id]);
        Employee::factory()->for($admin->organization)->create();
        $id = $this->createSchedule($admin, $this->standard());

        $this->actingAs($admin)->postJson("/api/v1/admin/schedules/{$id}/assignments", ['department_id' => $dept->public_id, 'effective_from' => '2026-12-07'])
            ->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/schedules/weekly?date=2026-12-08')->assertJsonPath('data.0.employees', 3);
    }

    public function test_horaire_d_une_autre_organisation_404(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->createSchedule($other, $this->standard());
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin)->getJson("/api/v1/admin/schedules/{$id}")->assertNotFound();
        $this->assertSame(1, WorkSchedule::withoutGlobalScopes()->count());
    }
}
