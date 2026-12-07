<?php

namespace Database\Factories;

use App\Models\AppPassword;
use App\Models\User;
use App\Support\AppPasswords;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AppPassword>
 */
class AppPasswordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->word(),
            'token_hash' => AppPasswords::hash(Str::random(24)),
        ];
    }

    /** The plain token this password accepts. */
    public function token(string $token): static
    {
        return $this->state(['token_hash' => AppPasswords::hash($token)]);
    }
}
