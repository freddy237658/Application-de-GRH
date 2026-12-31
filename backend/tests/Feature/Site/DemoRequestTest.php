<?php

namespace Tests\Feature\Site;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\DemoRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DemoRequestTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/site/demo-requests';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['innovpointage.contact_email' => 'contact@innovtech.test']);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [...[
            'name' => 'Awa Ngo Bassa',
            'phone' => '+237 6 90 00 00 00',
            'organization' => 'Collège Les Palmiers',
            'city' => 'Douala',
            'sector' => 'Écoles',
            'headcount' => '20 à 100',
            'message' => 'Le mode <hors ligne> & les photos',
        ], ...$override];
    }

    public function test_the_request_is_emailed_to_innovtech(): void
    {
        $this->postJson(self::URL, $this->payload())->assertCreated();

        Notification::assertSentOnDemand(DemoRequested::class, function (DemoRequested $n, array $channels, AnonymousNotifiable $to) {
            $text = $n->toMail($to)->render();

            return $to->routes['mail'] === 'contact@innovtech.test'
                && str_contains($text, '+237 6 90 00 00 00')
                && str_contains($text, 'Le mode <hors ligne> & les photos');
        });
    }

    public function test_active_operators_receive_it_when_no_address_is_configured(): void
    {
        config(['innovpointage.contact_email' => null]);
        $active = User::factory()->create(['organization_id' => null, 'role' => UserRole::PlatformOperator, 'status' => UserStatus::Active]);
        User::factory()->create(['organization_id' => null, 'role' => UserRole::PlatformOperator, 'status' => UserStatus::Disabled]);
        User::factory()->create();

        $this->postJson(self::URL, $this->payload())->assertCreated();

        Notification::assertSentOnDemandTimes(DemoRequested::class, 1);
        Notification::assertSentOnDemand(DemoRequested::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === $active->email);
    }

    public function test_it_fails_openly_when_nobody_can_receive_it(): void
    {
        config(['innovpointage.contact_email' => null]);

        $this->postJson(self::URL, $this->payload())->assertStatus(503)->assertJsonPath('code', 'contact_unavailable');
    }

    public function test_required_fields_and_phone_are_checked(): void
    {
        $this->postJson(self::URL, ['phone' => 'appelez-moi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'organization']);

        Notification::assertNothingSent();
    }

    public function test_robots_get_the_same_answer_but_nothing_is_sent(): void
    {
        $this->postJson(self::URL, $this->payload(['website' => 'http://spam.test']))->assertCreated();

        Notification::assertNothingSent();
    }

    public function test_requests_are_limited_per_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, $this->payload())->assertCreated();
        }

        $this->postJson(self::URL, $this->payload())->assertTooManyRequests();
    }
}
