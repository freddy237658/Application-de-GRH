<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_creer_un_employe(): void
    {
        $admin = User::factory()->create();
        $department = Department::factory()->for($admin->organization)->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/employees', [
            'employee_number' => 'emp-2026-001',
            'first_name' => 'Martin',
            'last_name' => 'Kamga',
            'job_title' => 'Technicien informatique',
            'department_id' => $department->public_id,
            'phone' => '+237 6 99 00 00 00',
            'hire_date' => '2026-01-05',
        ])->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-2026-001')
            ->assertJsonPath('data.full_name', 'Martin Kamga')
            ->assertJsonPath('data.department.id', $department->public_id)
            ->assertJsonMissingPath('data.organization_id');

        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.created']);
    }

    public function test_matricule_unique_dans_l_organisation(): void
    {
        $admin = User::factory()->create();
        Employee::factory()->for($admin->organization)->create(['employee_number' => 'EMP-2026-001']);
        Employee::factory()->create(['employee_number' => 'EMP-2026-002']); // autre organisation

        $this->actingAs($admin)->postJson('/api/v1/admin/employees', ['employee_number' => 'emp-2026-001', 'first_name' => 'A', 'last_name' => 'B'])
            ->assertUnprocessable()->assertJsonPath('errors.employee_number.0', 'Ce matricule est déjà attribué dans votre organisation.');
        $this->actingAs($admin)->postJson('/api/v1/admin/employees', ['employee_number' => 'EMP-2026-002', 'first_name' => 'A', 'last_name' => 'B'])
            ->assertCreated();
    }

    public function test_recherche_et_filtres(): void
    {
        $admin = User::factory()->create();
        $dept = Department::factory()->for($admin->organization)->create();
        Employee::factory()->for($admin->organization)->create(['first_name' => 'Martin', 'last_name' => 'Kamga', 'department_id' => $dept->id]);
        Employee::factory()->for($admin->organization)->create(['first_name' => 'Awa', 'last_name' => 'Ngo']);
        Employee::factory()->create(['first_name' => 'Martin', 'last_name' => 'Ailleurs']);

        $this->actingAs($admin)->getJson('/api/v1/admin/employees?q=martin kam')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson("/api/v1/admin/employees?department={$dept->public_id}")->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/employees')->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
        $this->actingAs($admin)->getJson('/api/v1/admin/employees?sort=password')->assertUnprocessable();
    }

    public function test_desactiver_conserve_l_historique(): void
    {
        $admin = User::factory()->create();
        $employee = Employee::factory()->for($admin->organization)->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/employees/{$employee->public_id}/deactivate")
            ->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->actingAs($admin)->getJson("/api/v1/admin/employees/{$employee->public_id}")->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/admin/employees?status=inactive')->assertJsonCount(1, 'data');
        $this->assertNotNull($employee->fresh()->deactivated_at);
    }

    public function test_employe_ou_departement_d_une_autre_organisation(): void
    {
        $admin = User::factory()->create();
        $other = Employee::factory()->create();
        $otherDept = Department::factory()->create();

        $this->actingAs($admin)->getJson("/api/v1/admin/employees/{$other->public_id}")->assertNotFound();
        $this->actingAs($admin)->postJson('/api/v1/admin/employees', [
            'employee_number' => 'X1', 'first_name' => 'A', 'last_name' => 'B', 'department_id' => $otherDept->public_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('department_id');
    }
}
