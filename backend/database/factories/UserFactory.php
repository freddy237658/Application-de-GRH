<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'org_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ];
    }

    public function hr(): static
    {
        return $this->state(['role' => 'hr']);
    }

    public function disabled(): static
    {
        return $this->state(['status' => 'disabled']);
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }

    public function invited(): static
    {
        return $this->state(['status' => 'invited', 'email_verified_at' => null, 'invited_at' => now()]);
    }

    public function platformOperator(): static
    {
        return $this->state(['role' => 'platform_operator', 'organization_id' => null]);
    }
}
