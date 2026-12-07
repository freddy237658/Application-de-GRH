<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_l_api_et_la_base_repondent(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('app', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonStructure(['status', 'app', 'database', 'redis', 'time']);
    }

    public function test_une_route_api_inconnue_renvoie_du_json(): void
    {
        $this->getJson('/api/v1/inexistant')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
