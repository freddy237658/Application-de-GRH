<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\OrganizationSettings;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'timezone' => 'Africa/Douala',
            'locale' => 'fr',
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Organization $organization) {
            $settings = new OrganizationSettings;
            $settings->organization_id = $organization->id;
            $settings->save();
        });
    }

    public function suspended(): static
    {
        return $this->state(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => 'Test']);
    }
}
