<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lire_et_modifier_les_parametres(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/settings')
            ->assertOk()->assertJsonPath('data.late_tolerance_minutes', 10)->assertJsonPath('data.timezone', 'Africa/Douala');

        $this->actingAs($admin)->putJson('/api/v1/admin/settings', ['late_tolerance_minutes' => 15, 'photo_missing_policy' => 'block'])
            ->assertOk()->assertJsonPath('data.late_tolerance_minutes', 15)->assertJsonPath('data.photo_missing_policy', 'block');

        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', ['timezone' => 'Mars/Olympus'])->assertUnprocessable();
    }
}
