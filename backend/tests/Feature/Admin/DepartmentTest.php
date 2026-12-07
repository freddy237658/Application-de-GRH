<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_creer_modifier_et_lister_un_departement(): void
    {
        $admin = User::factory()->create();
        $responsible = User::factory()->hr()->for($admin->organization)->create();

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/departments', [
            'name' => 'Informatique', 'code' => 'info', 'responsible_id' => $responsible->public_id,
        ])->assertCreated()->assertJsonPath('data.code', 'INFO')->assertJsonPath('data.responsible.id', $responsible->public_id)->json('data.id');

        $this->actingAs($admin)->putJson("/api/v1/admin/departments/{$id}", ['name' => 'Informatique et réseaux', 'code' => 'INFO'])
            ->assertOk()->assertJsonPath('data.name', 'Informatique et réseaux')->assertJsonPath('data.responsible', null);

        $this->actingAs($admin)->getJson('/api/v1/admin/departments?q=réseau')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'department.updated']);
    }

    public function test_code_unique_par_organisation_mais_reutilisable_ailleurs(): void
    {
        $admin = User::factory()->create();
        Department::factory()->for($admin->organization)->create(['code' => 'RH']);
        Department::factory()->create(['code' => 'COMPTA']); // autre organisation

        $this->actingAs($admin)->postJson('/api/v1/admin/departments', ['name' => 'Ressources humaines', 'code' => 'RH'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->actingAs($admin)->postJson('/api/v1/admin/departments', ['name' => 'Comptabilité', 'code' => 'COMPTA'])
            ->assertCreated();
    }

    public function test_responsable_d_une_autre_organisation_refuse(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/departments', ['name' => 'X', 'code' => 'X', 'responsible_id' => $other->public_id])
            ->assertUnprocessable()->assertJsonValidationErrors('responsible_id');
    }

    public function test_desactiver_un_departement_ne_desactive_pas_ses_employes(): void
    {
        $admin = User::factory()->create();
        $department = Department::factory()->for($admin->organization)->create();
        $employee = Employee::factory()->for($admin->organization)->create(['department_id' => $department->id]);

        $this->actingAs($admin)->postJson("/api/v1/admin/departments/{$department->public_id}/deactivate")
            ->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->assertSame('active', $employee->fresh()->status->value);
    }

    public function test_departement_d_une_autre_organisation_404(): void
    {
        $admin = User::factory()->create();
        $other = Department::factory()->create();

        $this->actingAs($admin)->getJson("/api/v1/admin/departments/{$other->public_id}")->assertNotFound();
        $this->actingAs($admin)->putJson("/api/v1/admin/departments/{$other->public_id}", ['name' => 'X', 'code' => 'X'])->assertNotFound();
        $this->actingAs($admin)->postJson("/api/v1/admin/departments/{$other->public_id}/deactivate")->assertNotFound();
    }
}
