<?php

namespace Tests\Feature\Admin;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_creer_un_kiosque_et_obtenir_un_code(): void
    {
        $admin = User::factory()->create();

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/devices', ['name' => 'Accueil siège', 'location_label' => 'Rez-de-chaussée'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.online', false)->json('data.id');

        $response = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code")
            ->assertOk()->assertJsonPath('ttl_seconds', 300);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $response->json('code'));

        // Seule l'empreinte est gardée.
        $this->assertDatabaseMissing('device_pairing_codes', ['code_hash' => $response->json('code')]);
        $this->assertDatabaseHas('device_pairing_codes', ['code_hash' => hash('sha256', str_replace('-', '', $response->json('code')))]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'device.pairing_code_created']);
    }

    public function test_nouveau_code_annule_le_precedent(): void
    {
        $admin = User::factory()->create();
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/devices', ['name' => 'Atelier'])->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code");
        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$id}/pairing-code");

        $device = Device::query()->where('public_id', $id)->firstOrFail();
        $this->assertSame(1, DB::table('device_pairing_codes')->where('device_id', $device->id)->whereNull('used_at')->count());
        $this->assertSame(2, DB::table('device_pairing_codes')->where('device_id', $device->id)->count());
    }

    public function test_isolation_et_modification(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $this->actingAs($other)->postJson('/api/v1/admin/devices', ['name' => 'Autre'])->json('data.id');

        $this->actingAs($admin)->getJson('/api/v1/admin/devices')->assertJsonCount(0, 'data');
        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$foreign}/pairing-code")->assertNotFound();
        $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$foreign}/revoke")->assertNotFound();
        $this->actingAs($other)->putJson("/api/v1/admin/devices/{$foreign}", ['name' => 'Entrée B'])->assertOk()->assertJsonPath('data.name', 'Entrée B');
    }
}
